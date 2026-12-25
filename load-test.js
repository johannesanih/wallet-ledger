import http from 'k6/http';
import { check } from 'k6';

export const options = { vus: 1, iterations: 1, batch: 30, batchPerHost: 30 };

const PORTS = [8000, 8001, 8002, 8003, 8004];
const url = (i, path) => `http://127.0.0.1:${PORTS[i % PORTS.length]}/api${path}`;

function uuid() {
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
  });
}

export function setup() {
  const res = http.post(
    url(0, '/login'),
    JSON.stringify({ email: 'ada@test.com', password: 'password' }),
    { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } }
  );
  return { token: res.json('token') };
}

export default function (data) {
  const send = (i, key) => ({
    method: 'POST',
    url: url(i, '/wallet/transfer'),
    body: JSON.stringify({ to_wallet_id: 2, amount: 10000 }), // ₦100
    params: {
      headers: {
        Authorization: `Bearer ${data.token}`,
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'Idempotency-Key': key,
      },
    },
  });

  // Test 1: the same payment 10 times
  const sameKey = uuid();
  const repeats = http.batch(Array.from({ length: 10 }, (_, i) => send(i, sameKey)));
  check(repeats, {
    'all repeats accepted': (all) => all.every((r) => r.status === 200 || r.status === 201),
  });

  // Test 2: 20 different payments, but money for only 9
  const rush = http.batch(Array.from({ length: 20 }, (_, i) => send(i, uuid())));
  check(rush, {
    '9 succeed': (all) => all.filter((r) => r.status === 201).length === 9,
    '11 refused': (all) => all.filter((r) => r.status === 422).length === 11,
  });

  const wallet = http.get(url(0, '/wallet'), {
    headers: { Authorization: `Bearer ${data.token}`, Accept: 'application/json' },
  });
  check(wallet, { 'balance is 0': (r) => r.json('balance') === 0 });
}