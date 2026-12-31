import unittest
from chatbot import reply
class ChatbotTests(unittest.TestCase):
    def test_tenant_faq(self):
        self.assertEqual(reply(" HOURS ", {"hours":"A"}), "A")
        self.assertNotEqual(reply("hours", {}), "A")
