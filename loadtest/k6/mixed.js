import http from 'k6/http';
import { check, sleep } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://web';
const SCENARIO = __ENV.SCENARIO || 'combined';
const OUT = __ENV.OUT || SCENARIO;
const TENANTS = parseInt(__ENV.TENANTS || '500', 10);

const POS_RATE = parseInt(__ENV.POS_RATE || '140', 10);
const FEEDS_PER_MINUTE = parseInt(__ENV.FEEDS_PER_MINUTE || '30', 10);
const SYNC_RATE = parseInt(__ENV.SYNC_RATE || '20', 10);
const SYNC_BATCH = parseInt(__ENV.SYNC_BATCH || '200', 10);
const SYNC_LATENCY_MS = parseInt(__ENV.SYNC_LATENCY_MS || '40', 10);
const DURATION = __ENV.DURATION || '300s';
const BASELINE_DURATION = __ENV.BASELINE_DURATION || '90s';
const NOISY_DURATION = __ENV.NOISY_DURATION || '180s';
const NOISY_CONCURRENCY = parseInt(__ENV.NOISY_CONCURRENCY || '8', 10);
const NOISY_TENANT = parseInt(__ENV.NOISY_TENANT || '1', 10);
const VICTIM_RATE = parseInt(__ENV.VICTIM_RATE || '60', 10);

const LIMITS = {
    posP95: parseInt(__ENV.LIMIT_POS_P95_MS || '500', 10),
    posFailed: parseFloat(__ENV.LIMIT_POS_FAILED || '0.01'),
    feedP95: parseInt(__ENV.LIMIT_FEED_P95_MS || '30000', 10),
    syncP95: parseInt(__ENV.LIMIT_SYNC_P95_MS || '5000', 10),
    failed: parseFloat(__ENV.LIMIT_FAILED || '0.01'),
    victimRatio: parseFloat(__ENV.LIMIT_VICTIM_RATIO || '1.5'),
};

const trendStats = ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'];

function sizeOf(id) {
    const position = (id - 1) % 20;
    if (position === 0) {
        return 'large';
    }

    return position <= 5 ? 'medium' : 'small';
}

function idsOf(size) {
    const ids = [];
    for (let id = 1; id <= TENANTS; id++) {
        if (sizeOf(id) === size) {
            ids.push(id);
        }
    }

    return ids;
}

const SMALL = idsOf('small');
const MEDIUM = idsOf('medium');
const LARGE = idsOf('large');
const POS_TENANTS = SMALL.concat(MEDIUM);

function randomOf(list) {
    return list[Math.floor(Math.random() * list.length)];
}

function pad(value, length) {
    return String(value).padStart(length, '0');
}

function productIndex(count) {
    return Math.floor(Math.pow(Math.random(), 2) * count);
}

const thresholds = {};

function posThresholds(filter) {
    thresholds[`http_req_duration{${filter}}`] = [`p(95)<${LIMITS.posP95}`];
    thresholds[`http_req_failed{${filter}}`] = [`rate<${LIMITS.posFailed}`];
    thresholds[`http_reqs{${filter}}`] = ['count>=0'];
}

function feedThresholds() {
    thresholds['http_req_duration{kind:feed}'] = [`p(95)<${LIMITS.feedP95}`];
    thresholds['http_req_failed{kind:feed}'] = [`rate<${LIMITS.failed}`];
    thresholds['http_reqs{kind:feed}'] = ['count>=0'];
}

function syncThresholds() {
    thresholds['http_req_duration{kind:sync}'] = [`p(95)<${LIMITS.syncP95}`];
    thresholds['http_req_failed{kind:sync}'] = [`rate<${LIMITS.failed}`];
    thresholds['http_reqs{kind:sync}'] = ['count>=0'];
}

function arrival(exec, rate, timeUnit, duration, vus, startTime) {
    return {
        executor: 'constant-arrival-rate',
        exec,
        rate,
        timeUnit,
        duration,
        preAllocatedVUs: vus,
        maxVUs: vus,
        startTime: startTime || '0s',
    };
}

function scenarios() {
    if (SCENARIO === 'feeds') {
        feedThresholds();

        return {
            feeds: arrival('feed', FEEDS_PER_MINUTE, '1m', DURATION, 40),
        };
    }

    if (SCENARIO === 'sync') {
        syncThresholds();

        return { sync: arrival('sync', SYNC_RATE, '1s', DURATION, 60) };
    }

    if (SCENARIO === 'combined') {
        posThresholds('kind:pos');
        feedThresholds();
        syncThresholds();

        return {
            pos: arrival('pos', POS_RATE, '1s', DURATION, POS_RATE * 2),
            feeds: arrival('feed', FEEDS_PER_MINUTE, '1m', DURATION, 40),
            sync: arrival('sync', SYNC_RATE, '1s', DURATION, 60),
        };
    }

    if (SCENARIO === 'fairness') {
        posThresholds('kind:pos,phase:before');
        posThresholds('kind:pos,phase:during');
        thresholds['http_req_duration{kind:noisy}'] = ['max>=0'];
        thresholds['http_reqs{kind:noisy}'] = ['count>=0'];

        return {
            victims_before: arrival(
                'victim_before',
                VICTIM_RATE,
                '1s',
                BASELINE_DURATION,
                VICTIM_RATE * 2,
            ),
            noisy: {
                executor: 'constant-vus',
                exec: 'noisy',
                vus: NOISY_CONCURRENCY,
                duration: NOISY_DURATION,
                startTime: BASELINE_DURATION,
            },
            victims_during: arrival(
                'victim_during',
                VICTIM_RATE,
                '1s',
                NOISY_DURATION,
                VICTIM_RATE * 2,
                BASELINE_DURATION,
            ),
        };
    }

    throw new Error(`Unknown SCENARIO ${SCENARIO}`);
}

export const options = {
    scenarios: scenarios(),
    thresholds,
    summaryTrendStats: trendStats,
    discardResponseBodies: true,
    setupTimeout: '60s',
};

export function setup() {
    const response = http.get(`${BASE_URL}/loadtest/tenants`, {
        responseType: 'text',
        headers: { Accept: 'application/json' },
    });
    if (response.status !== 200) {
        throw new Error(`Cannot read tenants: ${response.status}`);
    }

    const tenants = {};
    for (const tenant of JSON.parse(response.body).tenants) {
        tenants[tenant.id] = {
            first: Number(tenant.first_product_id),
            count: Number(tenant.product_count),
            registers: Number(tenant.registers),
        };
    }

    return { tenants };
}

function headers(tenant, extra) {
    return Object.assign(
        { 'X-Loadtest-Tenant': String(tenant), Accept: 'application/json' },
        extra || {},
    );
}

function posRequest(data, tenant, tags) {
    const profile = data.tenants[tenant];
    if (!profile) {
        return;
    }

    let response;
    if (Math.random() < 0.7) {
        const sequence = productIndex(profile.count) + 1;
        response = http.get(
            `${BASE_URL}/loadtest/products/search?barcode=2${pad(tenant, 5)}${pad(sequence, 7)}`,
            { headers: headers(tenant), tags, timeout: '10s' },
        );
    } else {
        const items = [];
        const lines = 1 + Math.floor(Math.random() * 3);
        for (let line = 0; line < lines; line++) {
            items.push({
                product_id: profile.first + productIndex(profile.count),
                quantity: 1,
            });
        }
        response = http.post(
            `${BASE_URL}/loadtest/sales`,
            JSON.stringify({
                register_no: 1 + Math.floor(Math.random() * profile.registers),
                payment_method: 1,
                items,
            }),
            {
                headers: headers(tenant, {
                    'Content-Type': 'application/json',
                }),
                tags,
                timeout: '10s',
            },
        );
    }

    check(response, {
        'pos status is 2xx': (r) => r.status >= 200 && r.status < 300,
    });
}

export function pos(data) {
    posRequest(data, randomOf(POS_TENANTS), { kind: 'pos' });
}

export function victim_before(data) {
    posRequest(data, randomOf(SMALL), { kind: 'pos', phase: 'before' });
}

export function victim_during(data) {
    posRequest(data, randomOf(SMALL), { kind: 'pos', phase: 'during' });
}

function feedRequest(tenant, tags) {
    const response = http.post(
        `${BASE_URL}/loadtest/feeds/generate`,
        JSON.stringify({ format: randomOf(['csv', 'json', 'xml']) }),
        {
            headers: headers(tenant, { 'Content-Type': 'application/json' }),
            tags,
            timeout: '60s',
        },
    );

    check(response, {
        'feed status is 2xx': (r) => r.status >= 200 && r.status < 300,
    });

    return response;
}

export function feed() {
    const pool = Math.random() < 0.2 ? LARGE : MEDIUM;
    feedRequest(randomOf(pool), { kind: 'feed' });
}

export function noisy() {
    const response = feedRequest(NOISY_TENANT, { kind: 'noisy' });
    if (response.status === 429) {
        sleep(Math.max(1, Number(response.headers['Retry-After'] || 1)));
    }
}

export function sync(data) {
    const tenant = randomOf(POS_TENANTS.concat(LARGE));
    const profile = data.tenants[tenant];
    const after = profile.first + productIndex(profile.count);
    const response = http.post(
        `${BASE_URL}/loadtest/marketplace/sync`,
        JSON.stringify({
            batch: SYNC_BATCH,
            after,
            latency_ms: SYNC_LATENCY_MS,
        }),
        {
            headers: headers(tenant, { 'Content-Type': 'application/json' }),
            tags: { kind: 'sync' },
            timeout: '15s',
        },
    );

    check(response, {
        'sync status is 2xx': (r) => r.status >= 200 && r.status < 300,
    });
}

function row(data, label, filter) {
    const duration = data.metrics[`http_req_duration{${filter}}`];
    const failed = data.metrics[`http_req_failed{${filter}}`];
    const requests = data.metrics[`http_reqs{${filter}}`];
    if (!duration || !duration.values) {
        return null;
    }

    return {
        label,
        count: requests ? requests.values.count : null,
        p50: duration.values.med,
        p95: duration.values['p(95)'],
        p99: duration.values['p(99)'],
        max: duration.values.max,
        failed: failed ? failed.values.rate : null,
    };
}

export function handleSummary(data) {
    const seconds = data.state.testRunDurationMs / 1000;
    const rows = [
        row(data, 'pos', 'kind:pos'),
        row(data, 'pos before', 'kind:pos,phase:before'),
        row(data, 'pos during noisy neighbour', 'kind:pos,phase:during'),
        row(data, 'feed', 'kind:feed'),
        row(data, 'noisy feed', 'kind:noisy'),
        row(data, 'sync', 'kind:sync'),
    ].filter((entry) => entry !== null);

    const before = rows.find((entry) => entry.label === 'pos before');
    const during = rows.find(
        (entry) => entry.label === 'pos during noisy neighbour',
    );
    const ratio =
        before && during && before.p95 > 0 ? during.p95 / before.p95 : null;
    const fairnessOk = ratio === null ? null : ratio <= LIMITS.victimRatio;

    const lines = [
        `scenario=${SCENARIO} tenants=${TENANTS} duration=${seconds.toFixed(1)}s`,
        'label\tcount\tp50_ms\tp95_ms\tp99_ms\tmax_ms\tfailed',
    ];
    for (const entry of rows) {
        lines.push(
            [
                entry.label,
                entry.count,
                entry.p50.toFixed(1),
                entry.p95.toFixed(1),
                entry.p99.toFixed(1),
                entry.max.toFixed(1),
                entry.failed === null
                    ? ''
                    : (entry.failed * 100).toFixed(2) + '%',
            ].join('\t'),
        );
    }
    if (ratio !== null) {
        lines.push(
            `fairness: victim p95 during/before = ${ratio.toFixed(2)} (limit ${LIMITS.victimRatio}) ${fairnessOk ? 'OK' : 'EXCEEDED'}`,
        );
    }
    const text = lines.join('\n') + '\n';

    return {
        stdout: text,
        [`/results/${OUT}.txt`]: text,
        [`/results/${OUT}.json`]: JSON.stringify(
            {
                scenario: SCENARIO,
                seconds,
                limits: LIMITS,
                rows,
                fairness: { ratio, ok: fairnessOk },
            },
            null,
            2,
        ),
    };
}
