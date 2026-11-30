import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import Mock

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
            result = search.search("darby", source, "gloire")
            self.assertEqual([[40, 1, 2]], result["references"])
            self.assertEqual([1.0], result["scores"])
            self.assertTrue(result["has_more"])
            second = search.search("darby", source, "gloire", 2)
            self.assertEqual([[1, 1, 1]], second["references"])
            self.assertFalse(second["has_more"])
            with self.assertRaisesRegex(ValueError, "does not exist"):
                search.search("darby", source, "gloire", 3)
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

    def test_cosine_scores_normalize_quantized_vectors_before_ranking(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory)
            vectors = np.zeros((2, DIMENSIONS), dtype=np.int8)
            vectors[0, :2] = [100, 100]
            vectors[1, 0] = 90
            np.savez(path / "darby.npz", references=np.array([[1, 1, 1], [1, 1, 2]]),
                     vectors=vectors, edition="darby", source="a" * 64, model="model")
            result = Search(FakeEncoder(), path).search("darby", "a" * 64, "gloire")
            self.assertEqual([[1, 1, 2]], result["references"])
            self.assertAlmostEqual(1.0, result["scores"][0])
            second = Search(FakeEncoder(), path).search("darby", "a" * 64, "gloire", 2)
            self.assertAlmostEqual(2 ** -0.5, second["scores"][0], places=6)

    def test_progressive_batches_continue_beyond_one_hundred_without_duplicates(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory)
            vectors = np.zeros((117, DIMENSIONS), dtype=np.int8)
            vectors[:, 0] = 127
            references = np.array([[1, 1, i + 1] for i in range(117)])
            np.savez(path / "darby.npz", references=references,
                     vectors=vectors, edition="darby", source="a" * 64, model="model")
            encoder = FakeEncoder()
            encoder.encode = Mock(wraps=encoder.encode)
            search = Search(encoder, path)
            first = search.search("darby", "a" * 64, "gloire")
            self.assertEqual(10, len(first["references"]))
            found = list(first["references"])
            result = first
            page = 2
            while result["has_more"]:
                result = search.search("darby", "a" * 64, "gloire", page)
                self.assertLessEqual(len(result["references"]), 5)
                self.assertEqual(len(found), result["start"])
                found.extend(result["references"])
                page += 1
            self.assertEqual(references.tolist(), found)
            self.assertEqual(1, encoder.encode.call_count)

    def test_no_initial_match_can_be_expanded_and_invalid_pages_are_rejected(self):
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory)
            vectors = np.zeros((2, DIMENSIONS), dtype=np.int8)
            vectors[:, 1] = 127
            np.savez(path / "darby.npz", references=np.array([[1, 1, 1], [1, 1, 2]]),
                     vectors=vectors, edition="darby", source="a" * 64, model="model")
            search = Search(FakeEncoder(), path)
            self.assertEqual([], search.search("darby", "a" * 64, "gloire")["references"])
            self.assertEqual(2, len(search.search("darby", "a" * 64, "gloire", 2)["references"]))
            for page in [0, -1, True, "2", 1000001]:
                with self.assertRaises(ValueError):
                    search.search("darby", "a" * 64, "gloire", page)


if __name__ == "__main__":
    unittest.main()
