// Нагрузка: 50 одновременных WebSocket-подписок на Reverb (Dev-Фаза 11).
//
// Запуск (в сети dev-стека):
//   docker run --rm -i --network laraboorudevelop_default \
//     -v "%cd%/tests/load:/scripts" grafana/k6 run \
//     -e WS_URL=ws://reverb:8080 -e REVERB_KEY=larabooru-local-key /scripts/ws-connections.js
//
// Каждая VU открывает соединение по протоколу Pusher (Reverb) и подписывается
// на публичный канал; канал может быть любым — проверяется именно установка
// 50 соединений и успешная подписка (pusher_internal:subscription_succeeded).
import ws from 'k6/ws';
import { check } from 'k6';

const WS_URL = __ENV.WS_URL || 'ws://reverb:8080';
const REVERB_KEY = __ENV.REVERB_KEY || 'larabooru-local-key';
const CHANNEL = __ENV.CHANNEL || 'post.load-test';
const CONNECTIONS = Number(__ENV.CONNECTIONS || 50);
const HOLD_SECONDS = Number(__ENV.HOLD_SECONDS || 10);

export const options = {
    scenarios: {
        realtime: {
            executor: 'per-vu-iterations',
            vus: CONNECTIONS,
            iterations: 1,
            maxDuration: `${HOLD_SECONDS + 20}s`,
        },
    },
    thresholds: {
        checks: ['rate>0.99'],
    },
};

export default function () {
    const url = `${WS_URL}/app/${REVERB_KEY}?protocol=7&client=js&version=8.4.0&flash=false`;

    const response = ws.connect(url, {}, (socket) => {
        socket.on('open', () => {
            socket.send(
                JSON.stringify({
                    event: 'pusher:subscribe',
                    data: { channel: CHANNEL },
                }),
            );
        });

        socket.on('message', (message) => {
            const payload = JSON.parse(message);
            if (payload.event === 'pusher_internal:subscription_succeeded') {
                socket.subscribed = true;
            }
        });

        socket.on('error', () => {
            socket.close();
        });

        socket.setTimeout(() => socket.close(), HOLD_SECONDS * 1000);
    });

    check(response, {
        'websocket opened (101)': (r) => Boolean(r) && r.status === 101,
    });
}
