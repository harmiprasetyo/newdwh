"""Independent SQLite model of transactional capture; not a Laravel/MySQL test."""
import sqlite3
from collections import Counter

db = sqlite3.connect(":memory:")
db.executescript("""
PRAGMA foreign_keys=ON;
CREATE TABLE raw(id INTEGER PRIMARY KEY);
CREATE TABLE runs(id INTEGER PRIMARY KEY, status TEXT, next_page INTEGER DEFAULT 1);
CREATE TABLE pages(id INTEGER PRIMARY KEY, run_id INTEGER REFERENCES runs(id), page INTEGER, n INTEGER, UNIQUE(run_id,page));
CREATE TABLE observations(page_id INTEGER REFERENCES pages(id), position INTEGER, raw_id INTEGER REFERENCES raw(id), UNIQUE(page_id,position));
INSERT INTO raw VALUES (1752),(1753),(7687);
INSERT INTO runs(id,status) VALUES(1,'CAPTURING');
""")
def capture(run, page, ids, limit=2, fail=False):
    with db:
        status, cursor = db.execute("SELECT status,next_page FROM runs WHERE id=?", (run,)).fetchone()
        assert status=="CAPTURING" and page==cursor
        assert len(ids)<=limit
        pid=db.execute("INSERT INTO pages(run_id,page,n) VALUES(?,?,?)",(run,page,len(ids))).lastrowid
        db.executemany("INSERT INTO observations VALUES(?,?,?)",((pid,i+1,raw) for i,raw in enumerate(ids)))
        if fail:
            raise RuntimeError("simulated failure")
        db.execute("UPDATE runs SET next_page=?,status=? WHERE id=?",(page+1,"CAPTURED" if len(ids)<limit else "CAPTURING",run))
def members(run):
    return Counter(r[0] for r in db.execute("SELECT raw_id FROM observations o JOIN pages p ON p.id=o.page_id WHERE p.run_id=?",(run,)))
capture(1,1,[1752,1752])
try:
    capture(1,2,[1753],fail=True)
except RuntimeError:
    pass
assert db.execute("SELECT next_page FROM runs WHERE id=1").fetchone()==(2,)
assert members(1)=={1752:2}
capture(1,2,[1753])
assert members(1)=={1752:2,1753:1}
assert db.execute("SELECT status FROM runs WHERE id=1").fetchone()==("CAPTURED",)
with db:
    db.execute("INSERT INTO runs(id,status) VALUES(2,'CAPTURING')")
capture(2,1,[1752,7687])
capture(2,2,[]) # empty terminal page
assert members(2)=={1752:1,7687:1}
assert members(1)=={1752:2,1753:1}
assert db.execute("SELECT COUNT(*) FROM raw").fetchone()==(3,)
with db:
    db.execute("INSERT INTO runs(id,status) VALUES(3,'CAPTURING')")
capture(3,1,[1752,7687])
with db:
    db.execute("UPDATE runs SET status='ABANDONED' WHERE id=3")
    db.execute("INSERT INTO runs(id,status) VALUES(4,'CAPTURING')")
assert members(3)=={1752:1,7687:1}
assert not members(4)
print("PASS: duplicate observations retained; failed page rolled back; retry; empty terminal page; old snapshots immutable; abandoned run retained; raw preserved.")
