"""Safe local FAQ prototype; no LLM calls or cross-tenant retrieval."""
def reply(message: str, tenant_faq: dict[str, str]) -> str:
    # FAQ must be loaded by the caller from authenticated tenant context.
    normalized = message.strip().casefold()
    for question, answer in tenant_faq.items():
        if normalized == question.strip().casefold():
            return answer
    return "กรุณาติดต่อเจ้าหน้าที่เพื่อสอบถามเพิ่มเติม"
