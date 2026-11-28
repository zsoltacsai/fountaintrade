import http from 'k6/http';
import { check } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://vps:8080';
const RATE = parseInt(__ENV.RATE || '20', 10);
const DURATION = __ENV.DURATION || '15m';
const PATHS = (__ENV.PATHS || '/,/login').split(',');

export const options = {
    discardResponseBodies: true,
    scenarios: {
        traffic: {
            executor: 'constant-arrival-rate',
            rate: RATE,
            timeUnit: '1s',
            duration: DURATION,
            preAllocatedVUs: 20,
            maxVUs: 100,
        },
    },
};

export default function () {
    const path = PATHS[Math.floor(Math.random() * PATHS.length)];
    const response = http.get(`${BASE_URL}${path}`, {
        timeout: '30s',
        tags: { name: path },
    });

    check(response, { 'status is 200': (r) => r.status === 200 });
}

export function handleSummary(data) {
    const metric = (name, field) =>
        (data.metrics[name] && data.metrics[name].values[field]) || 0;
    const result = {
        requests: metric('http_reqs', 'count'),
        failed: metric('http_req_failed', 'passes'),
        succeeded: metric('http_req_failed', 'fails'),
        p95_ms: metric('http_req_duration', 'p(95)'),
        max_ms: metric('http_req_duration', 'max'),
        dropped_iterations: metric('dropped_iterations', 'count'),
    };

    return {
        stdout: `${JSON.stringify(result)}\n`,
    };
}
