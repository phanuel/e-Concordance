#!/usr/bin/env python3
"""Local, single-process Bible embedding index and search service."""

import argparse
import hashlib
import json
import os
import re
import sys
import tempfile
import zipfile
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

os.environ["OPENBLAS_NUM_THREADS"] = "1"
os.environ["OMP_NUM_THREADS"] = "1"

import numpy as np
import onnxruntime as ort
from tokenizers import Tokenizer

DIMENSIONS = 384
INITIAL_LIMIT = 10
MORE_SIZE = 5
MINIMUM_SCORE = 0.82
MAXIMUM_SCORE_GAP = 0.015
EDITION = re.compile(r"^[a-z0-9]+(?:-[a-z0-9]+)*$")
SHA256 = re.compile(r"^[0-9a-f]{64}$")
REQUEST_PREFIX = re.compile(
    r"^\s*(?:(?:trouve|trouvez|cherche|cherchez|recherche|montre|montrez|donne|donnez)"
    r"(?:[\s-]+moi)?\s+)?(?:les?|des?)\s+(?:versets?|passages?)\s+"
    r"(?:qui\s+parlent?\s+(?:de|du|des)\b|qui\s+parlent?\s+d['’]|sur\b|concernant\b)\s*",
    re.IGNORECASE,
)


def search_text(query):
    stripped = REQUEST_PREFIX.sub("", query, count=1).strip()
    return stripped or query


def digest(path):
    result = hashlib.sha256()
    with path.open("rb") as source:
        for chunk in iter(lambda: source.read(1024 * 1024), b""):
            result.update(chunk)
    return result.hexdigest()


class Encoder:
    def __init__(self, model_dir):
        model = model_dir / "model_quantized.onnx"
        tokenizer = model_dir / "tokenizer.json"
        self.identity = "e5-int8-v1:" + digest(model) + ":" + digest(tokenizer)
        self.tokenizer = Tokenizer.from_file(str(tokenizer))
        self.tokenizer.enable_truncation(max_length=512)
        pad_id = self.tokenizer.token_to_id("<pad>")
        if pad_id is None:
            raise ValueError("Tokenizer does not define a padding token")
        self.tokenizer.enable_padding(pad_id=pad_id, pad_token="<pad>")
        options = ort.SessionOptions()
        options.intra_op_num_threads = 1
        options.inter_op_num_threads = 1
        self.session = ort.InferenceSession(str(model), sess_options=options, providers=["CPUExecutionProvider"])
        self.inputs = {item.name for item in self.session.get_inputs()}

    def encode(self, texts):
        tokens = self.tokenizer.encode_batch(texts)
        ids = np.asarray([token.ids for token in tokens], dtype=np.int64)
        mask = np.asarray([token.attention_mask for token in tokens], dtype=np.int64)
        values = {"input_ids": ids, "attention_mask": mask, "token_type_ids": np.zeros_like(ids)}
        output = self.session.run(None, {key: values[key] for key in self.inputs})[0]
        vectors = (output * mask[:, :, None]).sum(axis=1) / mask.sum(axis=1)[:, None]
        norms = np.linalg.norm(vectors, axis=1, keepdims=True)
        if vectors.shape[1] != DIMENSIONS or not np.isfinite(vectors).all() or np.any(norms == 0):
            raise ValueError("Invalid model output")
        return vectors / norms


def build(encoder, export_path, index_dir, batch_size):
    data = json.loads(export_path.read_text(encoding="utf-8"))
    edition, source, verses = data["edition"], data["source_sha256"], data["verses"]
    if not EDITION.fullmatch(edition) or not SHA256.fullmatch(source) or not verses:
        raise ValueError("Invalid or empty Bible export")
    references = np.asarray([[int(v["bible_book_id"]), int(v["chapter"]), int(v["verse"])] for v in verses], dtype=np.int32)
    if np.any(references <= 0) or len({tuple(row) for row in references}) != len(verses):
        raise ValueError("Invalid or duplicate Bible references")
    vectors = np.empty((len(verses), DIMENSIONS), dtype=np.int8)
    order = sorted(range(len(verses)), key=lambda i: len(verses[i]["text"]))
    for start in range(0, len(verses), batch_size):
        positions = order[start:start + batch_size]
        texts = ["passage: " + verses[i]["text"] for i in positions]
        vectors[positions] = np.rint(encoder.encode(texts) * 127).clip(-127, 127).astype(np.int8)
        if start % (batch_size * 100) == 0:
            print(f"{start + len(texts)}/{len(verses)}", flush=True)
    index_dir.mkdir(mode=0o750, parents=True, exist_ok=True)
    fd, temporary = tempfile.mkstemp(prefix=".index-", suffix=".npz", dir=index_dir)
    try:
        with os.fdopen(fd, "wb") as file:
            np.savez(file, references=references, vectors=vectors, edition=edition,
                     source=source, model=encoder.identity)
        os.chmod(temporary, 0o640)
        os.replace(temporary, index_dir / (edition + ".npz"))
    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)


class Search:
    def __init__(self, encoder, index_dir):
        self.encoder = encoder
        self.index_dir = index_dir
        self.cached_key = None
        self.cached = None
        self.ranking_key = None
        self.ranking = None

    def search(self, edition, source, query, page=1, book=None):
        if not isinstance(edition, str) or not EDITION.fullmatch(edition) or len(edition) > 64:
            raise ValueError("Invalid edition")
        if not isinstance(source, str) or not SHA256.fullmatch(source):
            raise ValueError("Invalid source fingerprint")
        if not isinstance(query, str) or not query.strip() or len(query) > 500:
            raise ValueError("Invalid search text")
        if type(page) is not int or page < 1 or page > 1000000:
            raise ValueError("Invalid results page")
        if book is not None and (type(book) is not int or book < 1 or book > 65535):
            raise ValueError("Invalid Bible book")
        path = self.index_dir / (edition + ".npz")
        stat = path.stat()
        key = (edition, stat.st_ino, stat.st_mtime_ns, stat.st_size)
        if key != self.cached_key:
            with np.load(path, allow_pickle=False) as index:
                references, vectors = index["references"], index["vectors"]
                metadata = (str(index["edition"]), str(index["source"]), str(index["model"]))
            if (references.ndim != 2 or references.shape[1] != 3 or vectors.dtype != np.int8
                    or vectors.shape != (len(references), DIMENSIONS) or not len(references)):
                raise ValueError("Invalid semantic index")
            self.cached = (references, vectors, metadata)
            self.cached_key = key
        references, vectors, metadata = self.cached
        if metadata != (edition, source, self.encoder.identity):
            raise ValueError("Semantic index is outdated")
        ranking_key = (key, search_text(query))
        if ranking_key != self.ranking_key:
            vector = self.encoder.encode(["query: " + ranking_key[1]])[0].astype(np.float32)
            scores = np.empty(len(vectors), dtype=np.float32)
            for start in range(0, len(vectors), 4096):
                block = vectors[start:start + 4096].astype(np.float32)
                norms = np.linalg.norm(block, axis=1)
                if np.any(norms == 0):
                    raise ValueError("Invalid zero vector in semantic index")
                scores[start:start + 4096] = (block @ vector) / norms
            scores = np.clip(scores, -1, 1)
            order = np.lexsort((np.arange(len(scores)), -scores))
            self.ranking = (order, scores)
            self.ranking_key = ranking_key
        order, scores = self.ranking
        if book is not None:
            order = order[references[order, 0] == book]
        if not len(order):
            if page > 1:
                raise ValueError("Results page does not exist")
            return {"references": [], "scores": [], "has_more": False, "start": 0}
        threshold = max(MINIMUM_SCORE, float(scores[order[0]]) - MAXIMUM_SCORE_GAP)
        initial = min(INITIAL_LIMIT, int(np.count_nonzero(scores[order] >= threshold)))
        start = 0 if page == 1 else initial + (page - 2) * MORE_SIZE
        stop = initial if page == 1 else start + MORE_SIZE
        if page > 1 and start >= len(order):
            raise ValueError("Results page does not exist")
        selection = order[start:stop]
        return {"references": references[selection].tolist(),
                "scores": scores[selection].tolist(), "has_more": stop < len(order),
                "start": start}


def serve(search, port):
    class Handler(BaseHTTPRequestHandler):
        def setup(self):
            super().setup()
            self.connection.settimeout(10)

        def do_POST(self):
            try:
                if self.path != "/search":
                    self.send_error(404)
                    return
                length = int(self.headers.get("Content-Length", "0"))
                if length < 1 or length > 8192:
                    self.send_error(400)
                    return
                request = json.loads(self.rfile.read(length))
                result = search.search(request["edition"], request["source"], request["query"],
                                       request.get("page", 1), request.get("book"))
                body = json.dumps(result, separators=(",", ":")).encode()
                self.send_response(200)
                self.send_header("Content-Type", "application/json")
                self.send_header("Content-Length", str(len(body)))
                self.end_headers()
                self.wfile.write(body)
            except (ValueError, KeyError, TypeError, OSError, EOFError, zipfile.BadZipFile) as error:
                print("Semantic search failed:", error, file=sys.stderr, flush=True)
                self.send_error(503, "Semantic index unavailable")

        def log_message(self, format, *args):
            pass

    HTTPServer(("127.0.0.1", port), Handler).serve_forever()


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--model-dir", type=Path, required=True)
    parser.add_argument("--index-dir", type=Path, required=True)
    subcommands = parser.add_subparsers(dest="command", required=True)
    index = subcommands.add_parser("build")
    index.add_argument("export", type=Path)
    index.add_argument("--batch-size", type=int, default=8, choices=range(1, 33))
    server = subcommands.add_parser("serve")
    server.add_argument("--port", type=int, default=8765)
    args = parser.parse_args()
    encoder = Encoder(args.model_dir)
    if args.command == "build":
        build(encoder, args.export, args.index_dir, args.batch_size)
    else:
        serve(Search(encoder, args.index_dir), args.port)


if __name__ == "__main__":
    main()
