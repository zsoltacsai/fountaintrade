import http from 'k6/http';
import { check } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://ft-rust-spike-http-app:8000';
const MAX_VUS = parseInt(__ENV.MAX_VUS || '200', 10);
const RATE = parseInt(__ENV.RATE || '40', 10);
const DURATION = __ENV.DURATION || '60s';

export const options = {
    scenarios: {
        inventory: {
            executor: 'constant-arrival-rate',
            rate: RATE,
            timeUnit: '1s',
            duration: DURATION,
            preAllocatedVUs: Math.min(MAX_VUS, RATE * 2),
            maxVUs: MAX_VUS,
        },
    },
    thresholds: {
        http_req_failed: ['rate<0.01'],
        'http_req_duration{name:inventory_list}': ['p(95)<60000'],
    },
};

export function setup() {
    const sessions = [];

    for (let index = 0; index < MAX_VUS; index++) {
        const page = http.get(`${BASE_URL}/login`, { tags: { name: 'setup_login_page' } });
        const xsrf = page.cookies['XSRF-TOKEN']?.[0]?.value;
        if (page.status !== 200 || !xsrf) {
            throw new Error(`Could not get login CSRF cookie for fixture user ${index}`);
        }

        const login = http.post(
            `${BASE_URL}/login`,
            {
                email: `benchmark-${index}@example.com`,
                password: 'benchmark-password',
            },
            {
                redirects: 0,
                tags: { name: 'setup_login' },
                headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) },
            },
        );
        const sessionCookie = login.cookies.laravel_session?.[0]?.value || '';
        if (login.status !== 302 || login.headers.Location !== '/app/inventory/products' || !sessionCookie) {
            throw new Error(`Could not authenticate fixture user ${index}: status=${login.status} location=${login.headers.Location} session=${Boolean(sessionCookie)}`);
        }
        sessions.push(sessionCookie);
    }

    return sessions;
}

export default function (sessions) {
    const sessionCookie = sessions[__VU - 1];
    if (!sessionCookie) {
        throw new Error(`No authenticated session exists for VU ${__VU}`);
    }
    const inventory = http.get(`${BASE_URL}/app/inventory/products`, {
        cookies: { laravel_session: sessionCookie },
        redirects: 0,
        tags: { name: 'inventory_list' },
    });
    if (inventory.status !== 200 || !inventory.headers['Content-Type']?.includes('application/json')) {
        console.log(`inventory request failed: status=${inventory.status} content_type=${inventory.headers['Content-Type']}`);
        check(inventory, {
            'inventory is tenant-authenticated': (response) => response.status === 200
                && response.headers['Content-Type']?.includes('application/json'),
        });
        return;
    }
    check(inventory, {
        'inventory is tenant-authenticated': (response) => response.status === 200
            && response.json().length === 1,
    });
}
