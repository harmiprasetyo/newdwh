import re,json,collections,hashlib,sys
from pathlib import Path
data=Path(sys.argv[1]).read_text()
# The dump writes one row per line. Interpret MySQL escaping without running SQL.
d={}
token=re.compile(r"'(?:\\.|''|[^'\\])*'|NULL|-?\d+(?:\.\d+)?",re.S)
def unwrap(v):
 if v=='NULL': return None
 if v[0]=="'":
  return re.sub(r"\\(.)",lambda m:{'n':'\n','r':'\r','t':'\t','0':'\0','b':'\b','Z':'\x1a'}.get(m[1],m[1]),v[1:-1]).replace("''","'")
 return int(v) if '.' not in v else v
for m in re.finditer(r'insert\s+into `([^\x60]+)`\(([^\n]+)\) values\s*\n(.*?);\s*\n',data,re.I|re.S):
 name,cols,vals=m.groups(); cols=re.findall(r'`([^\x60]+)`',cols)
 for row in vals.splitlines():
  if not row.strip(): continue
  vs=[unwrap(v) for v in token.findall(row)]
  assert len(vs)==len(cols),(name,len(vs),len(cols),row[:100])
  d.setdefault(name,[]).append(dict(zip(cols,vs)))
def get(n):return d['bekasi_lplpo_'+n]
def norm(n):return re.sub(r'\s+','',re.sub(r'^puskesmas\s+','',n.strip().lower()))
raw={r['id']:json.loads(r['payload']) for r in get('raw')}
items=get('items'); reports={r['id']:r for r in get('reports')}; faskes={f['id']:f for f in get('faskes')}
def ident(r):return (r['smiley_kode_sarana'].strip(),norm(r['nama_pkm']))
def key(r):return (*ident(r),r['nomor_lplpo'],r['tanggal'])
identities={ident(r):r for r in raw.values()}
report_targets=collections.defaultdict(set); target_reports=collections.defaultdict(set); wrong=0
for i in items:
 r=raw[i['raw_id']]; report=reports[i['report_id']]; f=faskes[report['faskes_id']]
 report_targets[i['report_id']].add(key(r));target_reports[key(r)].add(i['report_id'])
 wrong+=ident(r)!=(f['kode_sarana'].strip(),norm(f['nama_pkm']))
assert len(items)==len(raw)
stock_count=collections.Counter(s['item_id'] for s in get('stocks'))
assert all(stock_count[i['id']]==3 for i in items)
masters=collections.defaultdict(list)
for r in d['master_faskes']:
 if r['kodeKabupaten']=='3275' and r['typeFaskes']==1:masters[norm(r['namaFaskes'])].append(r['kodeFaskes'])
print({n:len(v) for n,v in d.items()})
print('identities',len(identities),'normalized PKM',len(set(i[1] for i in identities)),'wrong rows',wrong)
print('target reports',len(target_reports),'split old',sum(len(v)>1 for v in report_targets.values()),'merged targets',sum(len(v)>1 for v in target_reports.values()),'orphan reports',set(reports)-set(report_targets))
print('unadoptable existing faskes',[f for f in faskes.values() if (f['kode_sarana'].strip(),norm(f['nama_pkm'])) not in identities])
print('mapping outcomes',collections.Counter('AUTO' if len(masters[k[1]])==1 else 'UNMATCHED' if not masters[k[1]] else 'AMBIGUOUS' for k in identities))
print('unmatched',sorted((r['nama_pkm'],k[0]) for k,r in identities.items() if len(masters[k[1]])!=1))
print('unique master codes',len({masters[k[1]][0] for k in identities if len(masters[k[1]])==1}))
mismatch=0; bad_item_hash=0; conflicts=[]
for i in items:
 r=raw[i['raw_id']]; report=reports[i['report_id']]
 mismatch+=(r['nomor_lplpo'],r['tanggal'])!=(report['nomor_lplpo'],report['tanggal'])
 h=hashlib.sha256(json.dumps({'drug':i['obat_id'],'expired':i['expired_date'],'report':i['report_id']},ensure_ascii=False,separators=(',',':')).encode()).hexdigest()
 bad_item_hash+=h!=i['identity_hash']
print('header no/date mismatch',mismatch,'item hash mismatch',bad_item_hash)
id_by_key={(v['kode_sarana'].strip(),norm(v['nama_pkm'])):v['id'] for v in faskes.values()}
keys={(r['faskes_id'],r['nomor_lplpo'],r['tanggal']):i for i,r in reports.items()}
for rid, targets in report_targets.items():
 code,nm,no,dt=next(iter(targets)); new_f=id_by_key.get((code,nm))
 if new_f is not None and keys.get((new_f,no,dt),rid)!=rid: conflicts.append(rid)
print('report occupied destination',conflicts)
print('reports needing change',sum(id_by_key.get(next(iter(t))[:2])!=reports[rid]['faskes_id'] for rid,t in report_targets.items()))

# Independent, in-memory simulation of one-to-one reconstruction.
# This is not a Laravel or MariaDB integration test.
assert not conflicts and mismatch == bad_item_hash == 0
assert len(target_reports) == len(report_targets) == len(reports)
assert all(len(targets) == 1 for targets in report_targets.values())
assert all(len(ids) == 1 for ids in target_reports.values())
assert all(not f['mapping_manual'] for f in faskes.values())
protected = ['raw','items','stocks','obat','satuan','sources','sync_states','sync_logs']
def snapshot():
 return {n: hashlib.sha256(json.dumps(get(n),ensure_ascii=False,sort_keys=True).encode()).hexdigest() for n in protected}
before=snapshot()
next_id=max(faskes,default=0)+1
for identity,r in identities.items():
 if identity not in id_by_key:
  id_by_key[identity]=next_id
  faskes[next_id]={'id':next_id,'kode_sarana':identity[0],'nama_pkm':r['nama_pkm']}
  next_id+=1
 f=faskes[id_by_key[identity]]
 f['nama_pkm_normalized']=identity[1]
 f['identity_hash']=hashlib.sha256(json.dumps(list(identity),ensure_ascii=True,separators=(',',':')).encode()).hexdigest()
 f['kodeMasterFaskes']=masters[identity[1]][0] if len(masters[identity[1]])==1 else None
moves=0
for rid, targets in report_targets.items():
 dest=id_by_key[next(iter(targets))[:2]]
 moves+=int(reports[rid]['faskes_id']!=dest)
 reports[rid]['faskes_id']=dest
assert all(ident(raw[i['raw_id']])==(faskes[reports[i['report_id']]['faskes_id']]['kode_sarana'].strip(), norm(faskes[reports[i['report_id']]['faskes_id']]['nama_pkm'])) for i in items)
assert len({(r['faskes_id'],r['nomor_lplpo'],r['tanggal']) for r in reports.values()})==len(reports)
assert len(set(f['identity_hash'] for f in faskes.values()))==len(faskes)
assert before==snapshot()
assert all(reports[rid]['faskes_id']==id_by_key[next(iter(targets))[:2]] for rid,targets in report_targets.items())
print('SIMULATION PASS:',len(faskes),'identities;',moves,'report FK changes; zero wrong links; all protected table digests equal; second plan zero moves')
