import unittest
from router import route
class RoutingTests(unittest.TestCase):
    def test_tiers(self):
        self.assertEqual(route("general", 1), "cheap")
        self.assertEqual(route("general", 2), "medium")
        self.assertEqual(route("compliance", 1), "strong")
    def test_invalid(self):
        with self.assertRaises(ValueError):
            route("general", 0)
if __name__ == "__main__":
    unittest.main()
