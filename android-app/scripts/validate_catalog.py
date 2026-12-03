import json,re,pathlib
root=pathlib.Path(__file__).resolve().parents[2]
source=(root/'frontend-v3/src/content.ts').read_text()
catalog=json.loads((root/'android-app/app/src/main/assets/catalog.json').read_text())
cities=re.search(r'export const cities = \[(.*?)\]',source).group(1)
assert catalog['cities']==re.findall(r"'([^']+)'",cities)
services=re.findall(r"title:'([^']+)',description:'([^']+)'",source)
web_services = [dict(title=t, description=d) for t, d in services]
android_services = catalog['services']
# Retain exact copy parity for the four shared services. The two additional services are Android-only.
web_by_title = {service['title']: service for service in web_services}
assert len(web_services) == len(web_by_title) == 4
assert [s['title'] for s in android_services] == [
    'Residential Cleaning', 'Commercial Cleaning', 'Airbnb Cleaning',
    'Deep Cleaning', 'Move In / Move Out', 'Post-Construction Cleaning',
]
assert {s['title']: s for s in android_services if s['title'] not in {'Airbnb Cleaning', 'Post-Construction Cleaning'}} == web_by_title
assert android_services[2] == dict(title='Airbnb Cleaning', description='Cleaning for Airbnb rentals between guest stays.')
assert android_services[5] == dict(title='Post-Construction Cleaning', description='Cleaning after construction or renovation.')
for path in (root/'android-app/app/src/main').rglob('*.kt'):
    code=path.read_text()
    assert not re.search(r'WebView|ACTION_VIEW|CustomTabsIntent',code),path
print('Catalog parity and forbidden navigation checks passed')
