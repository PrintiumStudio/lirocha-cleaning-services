// Disposable adapter. Only loopback upstreams and the fixed mobile query surface.
import https from 'node:https';
import { readFile } from 'node:fs/promises';

const exact = new Map([
  ['/api/v1/tenant/context', 'GET'], ['/api/v1/auth/login', 'POST'],
  ['/api/v1/me', 'GET'], ['/api/v1/admin/overview', 'GET'],
  ['/api/v1/admin/estimates?limit=25&offset=0', 'GET'],
  ['/api/v1/admin/schedules?limit=25&offset=0', 'GET'], ['/api/v1/auth/logout', 'POST'],
]);
const tenantUuid = /^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/;
const [cert, key] = await Promise.all(['ADMIN_MOBILE_CERT', 'ADMIN_MOBILE_KEY'].map(k => readFile(process.env[k])));
function reply(res, status, data) {
  const body = JSON.stringify(data);
  res.writeHead(status, { 'Content-Type': 'application/json', 'Cache-Control': 'no-store',
    'Content-Length': Buffer.byteLength(body), 'X-Content-Type-Options': 'nosniff' });
  res.end(body);
}
const deny = (res, status) => reply(res, status, { error: 'Lab request unavailable' });
function loopback(raw) {
  if (typeof raw !== 'string' || !/^http:\/\/127\.0\.0\.1:[0-9]{1,5}$/.test(raw)) throw Error('Expected local lab origin');
  const u = new URL(raw);
  if (u.origin !== raw) throw Error('Invalid lab port');
  return raw;
}
async function bounded(stream, max) {
  const chunks = [];
  let length = 0;
  for await (const bytes of stream) {
    length += bytes.length;
    if (length > max) throw Error('Bound exceeded');
    chunks.push(bytes);
  }
  return Buffer.concat(chunks, length);
}
function project(path, data, tenant) {
  if (path.endsWith('/tenant/context')) {
    if (data.organization_id !== tenant || typeof data.active !== 'boolean' ||
      !Array.isArray(data.effective_modules) || data.effective_modules.length > 18 ||
      !data.effective_modules.every(x => typeof x === 'string' && /^[a-z][a-z_-]{0,30}$/.test(x))) throw Error('Invalid tenant');
    return { organization_id: tenant, active: data.active, effective_modules: data.effective_modules };
  }
  if (path.endsWith('/auth/login')) {
    if (!/^[a-f0-9]{64}$/.test(data.token) || data.expires_in !== 3600) throw Error('Invalid session');
    return { token: data.token, expires_in: data.expires_in };
  }
  if (path.endsWith('/auth/logout')) return { success: data.success === true };
  if (path.endsWith('/me')) {
    if (!['owner', 'staff', 'viewer'].includes(data.role)) throw Error('Invalid role');
    return { role: data.role };
  }
  if (path.endsWith('/overview')) {
    const accepted = data.estimates?.accepted ?? 0;
    if (![accepted, data.upcoming].every(x => Number.isInteger(x) && x >= 0 && x <= 2147483647)) throw Error('Invalid counts');
    return { estimates: { accepted }, upcoming: data.upcoming };
  }
  if (!Array.isArray(data.items) || data.items.length > 25) throw Error('Invalid results');
  if (path.includes('/estimates?')) {
    return { items: data.items.map(x => {
      const id = Number(x.id);
      if (!Number.isSafeInteger(id) || id < 1 || !['draft', 'requested', 'accepted', 'declined', 'expired'].includes(x.status)) throw Error('Invalid estimate');
      return { id, status: x.status };
    }) };
  }
  return { items: data.items.map(x => {
    if (typeof x.starts_at !== 'string' || x.starts_at.length > 40) throw Error('Invalid schedule');
    const normalized = x.starts_at.replace(' ', 'T').replace(/([+-]\d\d)$/, '$1:00');
    if (!/(Z|[+-]\d\d:\d\d)$/.test(normalized)) throw Error('Missing time offset');
    return { starts_at: new Date(normalized).toISOString() };
  }) };
}
function open(port, original, tenant) {
  const upstream = loopback(original);
  if (!tenantUuid.test(tenant)) throw Error('Invalid lab tenant');
  const server = https.createServer({ cert, key, minVersion: 'TLSv1.2', requestTimeout: 8000,
    headersTimeout: 5000, maxHeaderSize: 4096 }, async (req, res) => {
    const path = req.url;
    if (req.headers.host !== `127.0.0.1:${port}` || req.headers.origin || req.headers.cookie) {
      deny(res, 403); return;
    }
    if (!exact.has(path) || req.method !== exact.get(path)) { deny(res, 405); return; }
    const anon = path.endsWith('/tenant/context') || path.endsWith('/auth/login');
    const forward = { Accept: 'application/json' };
    if (!anon) {
      if (!/^Bearer [a-f0-9]{64}$/.test(req.headers.authorization ?? '')) { deny(res, 401); return; }
      forward.Authorization = req.headers.authorization;
    }
    try {
      let body;
      if (req.method === 'POST') {
        if (req.headers['content-type']?.split(';')[0] !== 'application/json') { deny(res, 415); return; }
        body = await bounded(req, 4096);
        const input = JSON.parse(body);
        if (path.endsWith('/auth/login')) {
          if (Object.keys(input).sort().join(',') !== 'email,password' ||
            typeof input.email !== 'string' || input.email.length > 254 ||
            typeof input.password !== 'string' || input.password.length > 256) { deny(res, 400); return; }
        } else if (JSON.stringify(input) !== '{}') { deny(res, 400); return; }
        forward.Origin = upstream;
        forward['Content-Type'] = 'application/json';
      }
      const response = await fetch(upstream + path, { method: req.method, headers: forward, body,
        redirect: 'manual', signal: AbortSignal.timeout(6000) });
      if (response.status !== 200) {
        await response.body?.cancel();
        deny(res, [400, 401, 403, 404, 429, 503].includes(response.status) ? response.status : 502);
        return;
      }
      if (response.headers.get('content-type')?.split(';')[0] !== 'application/json' ||
        !response.headers.get('cache-control')?.includes('no-store')) {
        await response.body?.cancel(); deny(res, 502); return;
      }
      reply(res, 200, project(path, JSON.parse(await bounded(response.body, 262144)), tenant));
    } catch { if (!res.headersSent) deny(res, 502); else res.destroy(); }
  });
  server.on('error', () => { console.error('Mobile lab listener failed'); process.exit(1); });
  server.listen(port, '127.0.0.1');
}
open(18443, process.env.LR_TENANT_A_URL, process.env.LR_TENANT_A_ID);
open(18444, process.env.LR_TENANT_B_URL, process.env.LR_TENANT_B_ID);
