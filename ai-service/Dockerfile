FROM python:3.12-slim
WORKDIR /app
COPY agent_engine.py cost.py router.py server.py ./
USER 65534:65534
ENV PYTHONDONTWRITEBYTECODE=1 AI_MOCK_BIND=0.0.0.0
CMD ["python","server.py"]
