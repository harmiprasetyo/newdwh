"""Independent synthetic reference check. Does not connect to the database."""
from collections import Counter, defaultdict
from decimal import Decimal

def candidate(row):
    return (
        row['master'] or ('SOURCE', row['source']),
        row['report'], row['date'], row['drug'], row['expiry'],
        tuple(None if x is None else Decimal(str(x)).quantize(Decimal('0.0001')) for x in row['quantities'])
    )

# Three synthetic pairs with the same multiplicity transitions as run 1 -> 2.
rows = {}
for a,b,master,drug in [(5907,5908,'27',1),(6562,6563,'28',2),(6662,6663,'28',3)]:
    for i,source in [(a,'A'),(b,'B')]:
        rows[i] = dict(master=master, source=source, report='R1', date='2026-11-30',
                       drug=drug, expiry='2028-12-31', quantities=['0.00','5','7','0','0','2','0','0','0','0','0'])
before = Counter({5907:2,6562:1,6563:1,6662:2})
after = Counter({5907:1,5908:1,6562:2,6662:1,6663:1})
def counts(members):
    result = Counter()
    for i,n in members.items():
        result[candidate(rows[i])] += n
    return result
assert counts(before) == counts(after)
assert sum(counts(after).values()) == 6
assert len(counts(after)) == 3
base=rows[5907]
assert candidate(base) != candidate(dict(base, expiry=None))
assert candidate(base) != candidate(dict(base,quantities=[None]+base['quantities'][1:]))
assert candidate(base) != candidate(dict(base,quantities=['10']+base['quantities'][1:]))
assert candidate(dict(base,master=None,source='A')) != candidate(dict(base,master=None,source='B'))
assert candidate(base) == candidate(dict(base,quantities=['0']+base['quantities'][1:]))
print('PASS: alias multiplicity, variant, expiry, null, decimal normalization and unmapped isolation')
