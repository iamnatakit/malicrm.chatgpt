import unittest
from decimal import Decimal
from cost import estimate_cost
class CostTests(unittest.TestCase):
    def test_cost(self):
        self.assertEqual(estimate_cost(1000, 500, Decimal("1"), Decimal("2")), Decimal("0.002"))
    def test_negative(self):
        with self.assertRaises(ValueError):
            estimate_cost(-1, 0, Decimal("1"), Decimal("2"))
