from stores.qdrant import QdrantProvider


class FakeHit:
    def __init__(self, doc, meta, score): self.document, self.metadata, self.score = doc, meta, score


class FakeClient:
    def __init__(self): self.added = []
    def add(self, collection_name, documents, metadata=None, **kw):
        self.added.append((collection_name, list(documents), metadata)); return ["id1"]
    def query(self, collection_name, query_text, limit=10, **kw):
        return [FakeHit("hello world", {"source": "a.txt"}, 0.91)]
    def get_collections(self): return type("R", (), {"collections": []})()


def test_flags():
    p = QdrantProvider()
    assert p.name == "qdrant" and p.embeds_internally is True


def test_store_passes_text(monkeypatch):
    p = QdrantProvider()
    c = FakeClient()
    out = p.store(c, "learn_docs", [{"text": "hello", "metadata": {"source": "a.txt"}}], None)
    assert out == {"stored": 1, "errors": 0}
    assert c.added[0][0] == "learn_docs" and c.added[0][1] == ["hello"]


def test_find_maps_hits():
    p = QdrantProvider()
    out = p.find(FakeClient(), "learn_docs", "hi", 5, None)
    assert out["results"][0]["text"] == "hello world"
    assert out["results"][0]["metadata"]["source"] == "a.txt"
    assert out["results"][0]["score"] == 0.91
