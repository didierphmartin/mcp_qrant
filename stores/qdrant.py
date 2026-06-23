from __future__ import annotations

from qdrant_client import QdrantClient

from stores.base import StoreError, VectorStoreProvider


class QdrantProvider:
    name = "qdrant"
    embeds_internally = True  # qdrant_client[fastembed] embeds text on add/query

    def connect(self, connection: dict) -> QdrantClient:
        mode = connection.get("mode", "local")
        if mode == "remote":
            url = connection.get("url")
            if not url:
                raise StoreError("qdrant remote mode needs a 'url'")
            return QdrantClient(url=url, api_key=connection.get("api_key") or None)
        path = connection.get("path")
        if not path:
            raise StoreError("qdrant local mode needs a 'path'")
        return QdrantClient(path=path)

    def test_connection(self, connection: dict) -> dict:
        try:
            self.connect(connection).get_collections()
            return {"ok": True}
        except Exception as e:  # noqa: BLE001 — surface to the UI
            return {"ok": False, "message": str(e)}

    def store(self, conn: QdrantClient, collection: str, items: list[dict], embedding: str | None) -> dict:
        docs = [str(i.get("text", "")) for i in items if str(i.get("text", "")).strip()]
        metas = [dict(i.get("metadata") or {}) for i in items if str(i.get("text", "")).strip()]
        if not docs:
            return {"stored": 0, "errors": 0}
        conn.add(collection_name=collection, documents=docs, metadata=metas)
        return {"stored": len(docs), "errors": 0}

    def find(self, conn: QdrantClient, collection: str, query: str, limit: int, embedding: str | None) -> dict:
        hits = conn.query(collection_name=collection, query_text=query, limit=limit)
        return {"results": [
            {"text": getattr(h, "document", None), "metadata": getattr(h, "metadata", {}) or {},
             "score": getattr(h, "score", None)}
            for h in hits
        ]}


_: VectorStoreProvider = QdrantProvider()
