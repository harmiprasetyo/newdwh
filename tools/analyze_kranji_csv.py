"""Reproduce the analysis from a CSV export, without changing any database."""
import csv
import json
import sys
from collections import Counter, defaultdict
from decimal import Decimal

path = sys.argv[1]
baseline = int(sys.argv[2]) if len(sys.argv) > 2 else 7644
end_id = int(sys.argv[3]) if len(sys.argv) > 3 else 7718

with open(path, encoding="utf-8-sig", newline="") as f:
    rows = list(csv.DictReader(f))

for row in rows:
    row["raw_id"] = int(row["raw_id"])
    row["p"] = json.loads(row["payload"])

rows = [row for row in rows if row["raw_id"] <= end_id]
old = [row for row in rows if row["raw_id"] <= baseline]
new = [row for row in rows if row["raw_id"] > baseline]

def key(row):
    payload = row["p"]
    return (
        row["nomor_lplpo"],
        payload["kode_obat_kfa"] or payload["nama_obat"].strip().lower(),
        payload["satuan"],
    )

history = defaultdict(list)
for row in old:
    history[key(row)].append(row)

differences = Counter()
directions = Counter()
expiry = []
for row in new:
    candidates = history[key(row)]
    if not candidates:
        differences[("NO_PREVIOUS_CANDIDATE",)] += 1
        continue
    same_identity = [previous for previous in candidates if previous["identity_hash"] == row["identity_hash"]]
    previous = max(same_identity or candidates, key=lambda p: p["raw_id"])
    before, after = previous["p"], row["p"]
    fields = tuple(sorted(k for k in before.keys() | after.keys() if before.get(k) != after.get(k)))
    differences[fields] += 1
    delta = Decimal(after["penerimaan_program"]) - Decimal(before["penerimaan_program"])
    directions["increase" if delta > 0 else "decrease" if delta < 0 else "same"] += 1
    if not same_identity:
        expiry.append((row["nama_obat"], previous["raw_id"], row["raw_id"], before["expired_date"], after["expired_date"]))

print("CSV rows", len(rows), "previous", len(old), "new", len(new))
print("Reports with new payloads", dict(Counter(row["nomor_lplpo"] for row in new)))
print("Changed fields", dict(differences))
print("Program receipts change", dict(directions))
print("Expiry candidates", expiry)
print("NOTE: previous chosen for diagnostic comparison only; not an effective version decision.")
