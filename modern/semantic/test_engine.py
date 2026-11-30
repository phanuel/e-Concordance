import json
import tempfile
import unittest
from pathlib import Path

import numpy as np

from engine import DIMENSIONS, Search, build, search_text


class FakeEncoder:
    identity = "model"

    def encode(self, texts):
        vectors = np.zeros((len(texts), DIMENSIONS), dtype=np.float32)
        for i, text in enumerate(texts):
            vectors[i, 0 if "gloire" in text else 1] = 1
        return vectors


class SemanticIndexTest(unittest.TestCase):
    def test_natural_language_request_prefix_does_not_hide_the_topic(self):
        self.assertEqual("Christ glorifié",
                         search_text("trouve-moi les versets qui parlent de Christ glorifié"))
        self.assertEqual("la prière", search_text("des passages sur la prière"))
        self.assertEqual("comment prier", search_text("comment prier"))
        self.assertEqual("les passages sur", search_text("les passages sur"))

    def test_build_ranking_and_stale_index(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory)
            source = "a" * 64
            export = path / "export.json"
            export.write_text(json.dumps({
                "edition": "darby", "source_sha256": source,
                "verses": [
                    {"bible_book_id": 1, "chapter": 1, "verse": 1, "text": "création"},
                    {"bible_book_id": 40, "chapter": 1, "verse": 2, "text": "gloire"},
                ],
            }), encoding="utf-8")
            encoder = FakeEncoder()
            build(encoder, export, path, 1)
            search = Search(encoder, path)
            self.assertEqual([[40, 1, 2], [1, 1, 1]], search.search("darby", source, "gloire")["references"])
            with self.assertRaisesRegex(ValueError, "outdated"):
                search.search("darby", "b" * 64, "gloire")
            encoder.identity = "other-model"
            with self.assertRaisesRegex(ValueError, "outdated"):
                search.search("darby", source, "gloire")
            with self.assertRaises(ValueError):
                search.search("../darby", source, "gloire")

    def test_duplicate_references_are_rejected(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory)
            verse = {"bible_book_id": 1, "chapter": 1, "verse": 1, "text": "gloire"}
            export = path / "export.json"
            export.write_text(json.dumps({
                "edition": "darby", "source_sha256": "a" * 64, "verses": [verse, verse],
            }), encoding="utf-8")
            with self.assertRaisesRegex(ValueError, "duplicate"):
                build(FakeEncoder(), export, path, 1)


if __name__ == "__main__":
    unittest.main()
