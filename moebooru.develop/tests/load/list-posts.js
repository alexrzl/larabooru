// Нагрузка: 100 RPS на список постов (Dev-Фаза 11).
//
// Запуск (в сети dev-стека, чтобы не гонять трафик через хост):
//   docker run --rm -i --network laraboorudevelop_default \
//     -v "%cd%/tests/load:/scripts" grafana/k6 run -e BASE_URL=http://nginx /scripts/list-posts.js
//
// Порог: 100 RPS выдерживаются, p95 < 500 мс, ошибок < 1%.
import http from 'k6/http';
import { check } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://nginx';
const DURATION = __ENV.DURATION || '30s';
const RATE = Number(__ENV.RATE || 100);

export const options = {
    scenarios: {
        list_posts: {
            executor: 'constant-arrival-rate',
            rate: RATE,
            timeUnit: '1s',
            duration: DURATION,
            preAllocatedVUs: Math.max(20, Math.ceil(RATE / 2)),
            maxVUs: RATE * 3,
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        http_req_duration: ['p(95)<500'],
    },
    summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

export default function () {
    // Публичное чтение: `API_PUBLIC_READ=true` (ADR-0013 — гость только читает).
    const response = http.get(`${BASE_URL}/api/v1/posts?per_page=20`, {
        tags: { name: 'list_posts' },
    });

    check(response, {
        'status is 200': (r) => r.status === 200,
        'body has data': (r) =>
            typeof r.body === 'string' && r.body.includes('"data"'),
    });
}
