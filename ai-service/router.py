"""Deterministic routing baseline; no provider calls or quality guarantees."""
def route(intent: str, complexity: int) -> str:
    if complexity not in (1, 2, 3):
        raise ValueError("complexity must be 1..3")
    if intent in {"compliance", "security"} or complexity == 3:
        return "strong"
    return "medium" if complexity == 2 else "cheap"
