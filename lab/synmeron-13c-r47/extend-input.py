import hashlib,json,pathlib,re,sys,zipfile,xml.etree.ElementTree as E
archive,p,lane1,lane2,evidence=map(pathlib.Path,sys.argv[1:])
sha=lambda b:hashlib.sha256(b).hexdigest()
assert sha(archive.read_bytes())=='66b7de02396721557c6950535c461462fcd66b507d60fa0acfee2ee9236e2582'
pins={
'baseline.lock':'008d3c5dd71084f4cfcb587b37068e76cbbb9abdeb1e04fbf32229b08ac46588',
'candidate.lock':'9e3d06e2c2598653059f668a13124282d68aa37c448693c8fcf073d74a720242',
'debug.xml':'51a6f3c6a2b9824cdb0dbc1db7dbb4cddea12644947bd788d44882424c59a406',
'ksp.json':'b14ee1dfc44fd02adf2d3beedee3c632c50ba6fdc2341600a372b832be5b40d0',
'pom-inventory.json':'5a448ec663568f5e25d5f7186260fe53aeca8e78c78e83c89cb8b5983d2dae74',
'release.xml':'8743f31119ff11db817521af8278dd54c80a5121ca1f2566e01c8055eb36c09a',
'review.json':'67eccaa82d3700b50e7019081e9af707413716234c26904849cfa2f5bc819bec',
'seed.xml':'4e11e3b3928d1c892f77a91a47719b1cb9863cb1072985db8325acd4bb905c22',
'union.init.gradle':'29f93453d3f55e4cb9d7d9f7b7d73a037885ac396e25567883c187e0907981c4',
'union.json':'b5f8a21701d20b092afdd7c8d851947f16f70ae504d3698eb53e8acb9bbde82b',
'unit-cases-reference.json':'925b4896836af04a1a677d9e11128436bd1e305830ed017ab63d9aa5422aeca2'}
with zipfile.ZipFile(archive) as z:
    assert len(z.namelist())==len(pins) and set(z.namelist())==set(pins) and z.testzip() is None
    for name,h in pins.items():
        b=z.read(name);assert sha(b)==h,name
        (p/name).write_bytes(b)
expected=json.loads((p/'pom-inventory.json').read_text())
assert len(expected)==len({(r['component'],r['file']) for r in expected})==159
assert sum(x['origin']=='google' for x in expected)==120 and sum(x['origin']=='central' for x in expected)==39
expected_map={r['component']:r for r in expected}
assert len(expected_map)==159
origins={'google':'https://dl.google.com/dl/android/maven2/','central':'https://repo.maven.apache.org/maven2/'}
for f,h,lane in [(lane1,'073db5d47d4272afadb0fc790d5364a5589d74861257c9a0223f64aa6d817475','one'),(lane2,'669ac7999c81d989ddbd2dbef4a34f3517bd9b5cc6b162451164c9881584c10c','two')]:
    assert sha(f.read_bytes())==h
    with zipfile.ZipFile(f) as z:
        assert len(z.namelist())==len(set(z.namelist()))==160 and z.testzip() is None
        report=json.loads(z.read('report.json'))
        assert report['lane']==lane and str(report['run_id'])=='51885009286' and report['commit']=='b4eb071d0f3eed69152ac572cdb4456abc557fb3'
        assert report['total']==report['matches']==159 and report['promotion'] is False and report['inventory_sha256']==pins['pom-inventory.json']
        records={r['component']:r for r in report['records']}
        assert len(report['records'])==159 and set(records)==set(expected_map)
        names={'report.json'}
        for coord,x in expected_map.items():
            g,a,v=coord.split(':')
            assert all(re.fullmatch(r'[A-Za-z0-9_.+\-]+',q) for q in (g,a,v))
            assert x['file']==f'{a}-{v}.pom' and re.fullmatch(r'[0-9a-f]{64}',x['sha256'])
            r=records[coord]
            url=origins[x['origin']]+'/'.join([g.replace('.','/'),a,v,x['file']])
            assert all(r[k]==x[k] for k in ('component','file','origin','sha256')) and r['status']=='match' and r['url']==url
            fname=f'{g}__{a}__{v}.pom';names.add(fname)
            b=z.read(fname);assert sha(b)==x['sha256']==r['observed_sha256'] and not re.search(br'<!\s*(?:DOCTYPE|ENTITY)',b,re.I)
            assert E.fromstring(b).findtext('{*}artifactId')==a
        assert names==set(z.namelist())
ns={'v':'https://schema.gradle.org/dependency-verification'}
original=(p/'seed.xml').read_bytes()
def state(b):
    root=E.fromstring(b)
    comps=root.findall('v:components/v:component',ns)
    m={}
    for c in comps:
        coord=':'.join(c.get(k) for k in ('group','name','version'))
        assert coord not in m
        m[coord]={}
        for a in c.findall('v:artifact',ns):
            n=a.get('name');assert n not in m[coord]
            m[coord][n]=tuple(E.tostring(h) for h in a.findall('v:sha256',ns))
    return root,m
root,before=state(original)
assert len(before)==501 and sum(len(h) for arts in before.values() for h in arts.values())==844
assert root.findtext('v:configuration/v:verify-metadata',namespaces=ns)=='true'
assert set(expected_map)<=set(before)
extended=original
inserted=[]
for coord,x in sorted(expected_map.items()):
    g,a,v=coord.split(':')
    filename=x['file'];digest=x['sha256']
    assert filename not in before[coord]
    # Exact bytes of every historical XML entry remain unchanged.
    start=f'      <component group="{g}" name="{a}" version="{v}">'.encode()
    assert extended.count(start)==1
    pos=extended.index(start);end=extended.index(b'      </component>',pos)
    block=(f'         <artifact name="{filename}">\n'
           f'            <sha256 value="{digest}" origin="R46 independently verified official Maven POM"/>\n'
           f'         </artifact>\n').encode()
    extended=extended[:end]+block+extended[end:]
    inserted.append(block)
reverse=extended
for block in inserted:
    assert reverse.count(block)==1
    reverse=reverse.replace(block,b'',1)
assert reverse==original
_,after=state(extended)
assert set(after)==set(before)
assert all(all(after[c][a]==h for a,h in arts.items()) for c,arts in before.items())
added={(c,a) for c,arts in after.items() for a in arts if a not in before[c]}
assert added=={(r['component'],r['file']) for r in expected}
assert sum(len(h) for arts in after.values() for h in arts.values())==1003
(p/'seed-original.xml').write_bytes(original)
(p/'seed.xml').write_bytes(extended)
(evidence/'lab-only-seed.xml').write_bytes(extended)
(evidence/'seed-extension.json').write_text(json.dumps({'base_sha256':sha(original),'extended_sha256':sha(extended),'candidate_sha256':pins['candidate.lock'],'original_hashes':844,'new_pom_hashes':159,'final_hashes':1003,'component_count':501,'original_bytes_restored_by_removing_insertions':True,'pom_artifacts':[17887087191,17887157008],'promotion':False},sort_keys=True,indent=2)+'\n')
print('13C_R47_SEED_EXTENSION_PASS 844 + 159 = 1003; 501 components; 318 POM bytes checked; promotion=false',flush=True)
