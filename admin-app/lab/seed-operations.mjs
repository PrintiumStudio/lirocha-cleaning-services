// Only synthetic records on the existing isolated tenant A.
import { randomUUID } from 'node:crypto';
const { LR_TENANT_A_URL: base, LR_OWNER_PW: pw, SYNMERON_ADMIN_WRITE_LAB: opt } = process.env;
if (opt !== '1' || !/^http:\/\/127\.0\.0\.1:[0-9]{1,5}$/.test(base) || !pw) throw Error('No disposable tenant');
async function call(path, body, token, expected) {
  const headers = { Accept: 'application/json', Origin: base, 'Content-Type': 'application/json' };
  if (token) headers.Authorization = 'Bearer ' + token;
  const r = await fetch(base + '/api/v1/' + path, { method: 'POST', headers, body: JSON.stringify(body),
    redirect: 'manual', signal: AbortSignal.timeout(10000) });
  if (r.status !== expected) throw Error('Fixture endpoint ' + path.split('/').slice(0, 2).join('/') + ' HTTP ' + r.status);
  return r.json();
}
const token = (await call('auth/login', { email: 'owner@example.invalid', password: pw }, null, 200)).token;
if (!/^[a-f0-9]{64}$/.test(token)) throw Error('Invalid disposable auth');
const write = (route, body, code = 200) => call(route, body, token, code);
async function fixture() {
  const lead = await write('leads', { name: 'Synthetic Admin Android', email: 'case-' + randomUUID() + '@example.invalid',
    phone: '5550100', city: 'Manchester', service: 'Residential Cleaning' }, 201);
  await write('admin/leads/' + lead.id + '/transition', { expected_status: 'new', status: 'contacted' });
  const c = await write('admin/leads/' + lead.id + '/convert', { expected_status: 'contacted' }, 201);
  const estimate = await write('admin/estimates', { lead_id: lead.id, version: 1,
    rooms: [{ id: 1, type: 'bedroom', size: 'M', heavy: false, position: 0 }],
    service: 'residential', frequency: 'onetime', city: 'Manchester' }, 201);
  await write('admin/estimates/' + estimate.id + '/transition', { expected_status: 'draft', status: 'requested' });
  await write('admin/estimates/' + estimate.id + '/transition', { expected_status: 'requested', status: 'accepted' });
  return { estimate: estimate.id, client: c.client_id };
}
try {
  const main = await fixture();
  const drop = await fixture();
  const conflict = await fixture();
  const held = await write('admin/jobs', { estimate_id: conflict.estimate }, 201);
  await write('admin/jobs/' + held.id + '/schedule', { expected_status: 'pending', starts_at: '2091-01-15T09:00:00-05:00',
    ends_at: '2091-01-15T10:00:00-05:00', timezone: 'America/New_York' });
  const prop = await write('admin/home-dna/create', { client_id: main.client, request_key: randomUUID(), profile: {
    label: 'Synthetic native property', sqft: 1200,
    rooms: [{ key: 7, type: 'bedroom', size: 'M', sqft: 160, floor: 'hardwood', surfaces: ['wood'], delicate: false, heavy: false }],
    pets: [], restrictions: [], preferences: [],
  } }, 201);
  const crew = await write('admin/governance/team', { display_name: 'Synthetic native crew', work_role: 'Contractor' }, 201);
  const values = [main.estimate, drop.estimate, prop.id, crew.id].map(Number);
  if (!values.every(n => Number.isSafeInteger(n) && n > 0)) throw Error('Invalid fixture ids');
  console.log(values.join(' '));
} finally {
  await call('auth/logout', {}, token, 200);
}
