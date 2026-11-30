import json,re,pathlib
root=pathlib.Path(__file__).resolve().parents[2]
source=(root/'frontend-v3/src/content.ts').read_text()
catalog=json.loads((root/'android-app/app/src/main/assets/catalog.json').read_text())
cities=re.search(r'export const cities = \[(.*?)\]',source).group(1)
assert catalog['cities']==re.findall(r"'([^']+)'",cities)
services=re.findall(r"title:'([^']+)',description:'([^']+)'",source)
assert catalog['services']==[dict(title=t,description=d) for t,d in services]
for path in (root/'android-app/app/src/main').rglob('*.kt'):
    code=path.read_text()
    assert not re.search(r'WebView|ACTION_VIEW|CustomTabsIntent',code),path
print('Catalog parity and forbidden navigation checks passed')
