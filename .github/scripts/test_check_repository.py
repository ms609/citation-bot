"""Offline tests for the tracked path and text checks."""

import codecs
import subprocess
import tempfile
import unittest
from pathlib import Path

from check_repository import check_repository, path_errors, text_errors


class RepositoryTests(unittest.TestCase):
    def test_same_basename_in_different_directories_is_valid(self):
        paths = ["src/Read-me.txt", "src/App.php", "docs/app.php", ".github/workflows/ci.yml"]
        self.assertEqual(list(path_errors(paths)), [])

    def test_case_collisions_in_both_orders(self):
        for first, second in [
            ("src/Title.php", "src/title.php"),
            ("src/API/a.php", "src/api/b.php"),
            ("src/entry", "src/ENTRY/file.php"),
            ("src/data", "src/data/file.php"),
        ]:
            for pair in [(first, second), (second, first)]:
                with self.subTest(pair=pair):
                    errors = list(path_errors(pair))
                    self.assertEqual(len(errors), 1)
                    self.assertIn("case-insensitive collision", errors[0])

    def test_whitespace_in_filenames(self):
        for path in ["src/Read me.txt", "src/ name", "name ", "a\tb", "a\nb", "a\u00a0b"]:
            with self.subTest(path=path):
                self.assertIn("whitespace", next(path_errors([path]), ""))

    def test_whitespace_in_directories(self):
        for path in ["src/test data/a.php", "a /file", " docs/index", "foo\tbar/file", "x\u202fy/file"]:
            with self.subTest(path=path):
                self.assertIn("whitespace", next(path_errors([path]), ""))

    def test_nonportable_components(self):
        for path in ["café.txt", "図/a.php", "a\x7f", "bad\udcff"]:
            with self.subTest(path=path):
                self.assertTrue(list(path_errors([path])))

    def test_valid_text_and_escaped_fixtures(self):
        text = 'École, 東京, कि, Q\u0307, "\\u{0301}"'
        self.assertEqual(list(text_errors("test.php", text.encode())), [])

    def test_text_diagnostics(self):
        for data, expected in [
            (codecs.BOM_UTF8 + b"title", "1: unexpected UTF-8 BOM"),
            (b"first\n\xff", "2: invalid UTF-8"),
            (b"first\n\0", "2: unexpected NUL"),
            ("first\ne\u0301".encode(), "2:1: non-NFC text starting at U+0065 U+0301, expected U+00E9"),
        ]:
            with self.subTest(data=data):
                self.assertIn(f"test.php:{expected}", next(text_errors("test.php", data)))

    def test_workflow_path_with_invisible_mark(self):
        path = ".github/workflows/test-suite.yml"
        line = "  - '.github/workflows/config-lint.yml'"
        self.assertEqual(list(text_errors(path, line.encode())), [])
        for mark in ["\u200e", "\u200b", "\u202e"]:
            data = ("paths-ignore:\n" + line[:-1] + mark + "'").encode()
            error = next(text_errors(path, data))
            self.assertIn(f"{path}:2:", error)
            self.assertIn(f"U+{ord(mark):04X}", error)
            self.assertEqual(list(text_errors("fixture.php", data)), [])

    def test_index_without_checkout(self):
        # Construct both spellings directly in Git, including on a Mac.
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)

            def git(*args, data=b""):
                return subprocess.check_output(["git", *args], input=data, cwd=root)

            git("init", "--quiet")
            git("config", "core.ignorecase", "false")
            for path, content in [
                ("src/Title.php", b"title"),
                ("src/title.php", b"title"),
                ("src/assets/CiteBot.png", b"\x89PNG\x00"),
                ("src/bad.php", b"\xff"),
                ("src/name\nwith-newline", b"valid"),
            ]:
                oid = git("hash-object", "-w", "--stdin", data=content).strip().decode()
                git("update-index", "--add", "--cacheinfo", f"100644,{oid},{path}")
            errors = list(check_repository(root))
            self.assertEqual(len(errors), 3, errors)
            self.assertTrue(any("Title.php" in e and "title.php" in e for e in errors))
            self.assertTrue(any("bad.php:1: invalid UTF-8" in e for e in errors))
            self.assertTrue(any("whitespace" in e for e in errors))
