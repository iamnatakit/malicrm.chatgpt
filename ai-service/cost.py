from decimal import Decimal
def estimate_cost(input_tokens: int, output_tokens: int, input_per_million: Decimal, output_per_million: Decimal) -> Decimal:
    if min(input_tokens, output_tokens, input_per_million, output_per_million) < 0:
        raise ValueError("negative usage or rate")
    if not input_per_million.is_finite() or not output_per_million.is_finite():
        raise ValueError("nonfinite rate")
    return (input_tokens * input_per_million + output_tokens * output_per_million) / Decimal(1000000)
