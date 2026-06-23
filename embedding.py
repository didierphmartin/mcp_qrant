from __future__ import annotations

# Embedding models the store node may offer (used only by providers whose
# descriptor has embeds_internally=false; Qdrant self-embeds and ignores this).
# The factory that turns an id into a LangChain Embeddings lands in Phase 2.
EMBEDDING_CATALOG: list[dict] = [
    {"id": "fastembed:bge-small-en-v1.5", "label": "FastEmbed BGE small (local)",
     "provider": "fastembed", "dimensions": 384, "requires_credentials": False},
    {"id": "hf:all-MiniLM-L6-v2", "label": "HuggingFace all-MiniLM-L6-v2 (local)",
     "provider": "huggingface", "dimensions": 384, "requires_credentials": False},
    {"id": "openai:text-embedding-3-small", "label": "OpenAI text-embedding-3-small",
     "provider": "openai", "dimensions": 1536, "requires_credentials": True},
    {"id": "openai:text-embedding-3-large", "label": "OpenAI text-embedding-3-large",
     "provider": "openai", "dimensions": 3072, "requires_credentials": True},
]


def catalog() -> list[dict]:
    return list(EMBEDDING_CATALOG)
