import http from 'k6/http';
import { check, sleep } from 'k6';

const base = (__ENV.STAGING_BASE_URL || '').replace(/\/$/, '');
const allowedHost = __ENV.STAGING_ALLOWED_HOST || '';
const host = base.replace(/^https?:\/\//, '').split('/')[0];
if (__ENV.CONFIRM_STAGING !== 'yes' || !allowedHost || host !== allowedHost ||
    !/^https?:\/\//.test(base) || /(^|\.)kneayerngvipphoneshop\.com\.kh(?::\d+)?$/i.test(host)) {
  throw new Error('Explicit staging host and CONFIRM_STAGING=yes required; production is forbidden.');
}

export const options = {
  vus: 2,
  duration: '30s',
  maxRedirects: 0,
  thresholds: {
    http_req_duration: ['p(95)<2000'],
    checks: ['rate>0.99'],
  },
};

export default function () {
  const response = http.get(`${base}/search?keyword=phone`, { timeout: '5s' });
  check(response, {
    'successful page or expected rate limit': r => r.status === 200 || r.status === 429,
    'retry header on 429': r => r.status !== 429 || Number(r.headers['Retry-After']) > 0,
  });
  // Each VU submits at most one request/second. No writes or payment calls.
  sleep(1);
}
