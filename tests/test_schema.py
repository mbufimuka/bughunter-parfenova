import sqlite3
import unittest
from pathlib import Path
from html.parser import HTMLParser

ROOT = Path(__file__).resolve().parents[1]

class Links(HTMLParser):
    def __init__(self):
        super().__init__()
        self.paths = []
    def handle_starttag(self, tag, attrs):
        for key, value in attrs:
            if key in ("href", "src") and value and not value.startswith(("#", "http")):
                self.paths.append(value)

class DesignTests(unittest.TestCase):
    def setUp(self):
        self.db = sqlite3.connect(":memory:")
        self.db.executescript((ROOT/"database/schema.sql").read_text(encoding="utf-8"))
    def tearDown(self):
        self.db.close()
    def test_entities_and_relations(self):
        names = {r[0] for r in self.db.execute("SELECT name FROM sqlite_master WHERE type='table'")}
        self.assertEqual(names, {"users", "projects", "bugs", "comments", "bug_history"})
        self.assertEqual(self.db.execute("PRAGMA foreign_keys").fetchone()[0], 1)
        relations = sum(len(self.db.execute(f"PRAGMA foreign_key_list({name})").fetchall()) for name in names)
        self.assertEqual(relations, 8)
    def test_invalid_reference(self):
        with self.assertRaises(sqlite3.IntegrityError):
            self.db.execute("INSERT INTO projects(code,name,lead_id) VALUES ('P','Project',99)")
    def test_roles(self):
        with self.assertRaises(sqlite3.IntegrityError):
            self.db.execute("INSERT INTO users(full_name,email,password_hash,role) VALUES ('A','a@b.test','hash','other')")
    def test_preview_links(self):
        parser = Links()
        parser.feed((ROOT/"index.html").read_text(encoding="utf-8"))
        for path in parser.paths:
            self.assertTrue((ROOT/path).is_file(), path)

if __name__ == "__main__":
    unittest.main()
