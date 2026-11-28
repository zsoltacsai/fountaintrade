import http from 'k6/http';
import { check } from 'k6';

const BASE_URL = __ENV.BASE_URL || 'http://web';
const SCENARIO = __ENV.SCENARIO || 'peak';
const OUT = __ENV.OUT || SCENARIO;
const TENANTS = parseInt(__ENV.TENANTS || '500', 10);
const STEP_SECONDS = parseInt(__ENV.STEP_SECONDS || '60', 10);

const NOUNS = [
    'Apple',
    'Bread',
    'Butter',
    'Candle',
    'Cheese',
    'Coffee',
    'Cookie',
    'Cream',
    'Dish',
    'Eraser',
    'Flour',
    'Glove',
    'Honey',
    'Ink',
    'Jam',
    'Juice',
    'Kettle',
    'Lamp',
    'Lemon',
    'Milk',
    'Mug',
    'Napkin',
    'Notebook',
    'Oil',
    'Pasta',
    'Pencil',
    'Pepper',
    'Plate',
    'Rice',
    'Salt',
    'Soap',
    'Sock',
    'Sugar',
    'Tea',
    'Towel',
    'Umbrella',
    'Vase',
    'Water',
    'Yogurt',
    'Zipper',
];

const SIZES = {
    small: { registers: 1 },
    medium: { registers: 2 },
    large: { registers: 4 },
};

const MIX = [
    ['barcode', 0.6],
    ['search', 0.07],
    ['sale', 0.22],
    ['list', 0.06],
    ['daily', 0.04],
    ['monthly', 0.01],
];

const PROFILES = {
    smoke: { active: 0.05, perRegister: 0.5, duration: '20s' },
    warmup: { active: 0.2, perRegister: 1, duration: '120s' },
    baseline: { active: 0.05, perRegister: 0.5, duration: '180s' },
    peak: { active: 0.2, perRegister: 2, duration: '300s' },
    stress: {
        active: 0.2,
        perRegister: 2,
        factors: (__ENV.STRESS_FACTORS || '0.25,0.5,0.75,1,1.25,1.5,2,2.5,3')
            .split(',')
            .map(Number),
    },
};

const profile = PROFILES[SCENARIO];
if (!profile) {
    throw new Error(`Unknown SCENARIO ${SCENARIO}`);
}

function sizeOf(id) {
    const position = (id - 1) % 20;
    if (position === 0) {
        return 'large';
    }

    return position <= 5 ? 'medium' : 'small';
}

function activeRegisters(share) {
    const bySize = { small: [], medium: [], large: [] };
    for (let id = 1; id <= TENANTS; id++) {
        bySize[sizeOf(id)].push(id);
    }

    const registers = [];
    for (const size of Object.keys(bySize)) {
        const ids = bySize[size];
        const active = ids.slice(
            0,
            Math.max(1, Math.round(ids.length * share)),
        );
        for (const id of active) {
            for (
                let register = 1;
                register <= SIZES[size].registers;
                register++
            ) {
                registers.push({ tenant: id, register });
            }
        }
    }

    return registers;
}

const REGISTERS = activeRegisters(profile.active);
const BASE_RATE = Math.max(
    1,
    Math.round(REGISTERS.length * profile.perRegister),
);
const MAX_IN_FLIGHT = parseInt(
    __ENV.MAX_IN_FLIGHT || String(REGISTERS.length * 2),
    10,
);

const trendStats = ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'];
const thresholds = {
    http_req_failed: ['rate<1'],
    http_req_duration: ['p(95)<600000'],
};
for (const [name] of MIX) {
    thresholds[`http_req_duration{name:${name}}`] = ['p(95)<600000'];
    thresholds[`http_req_failed{name:${name}}`] = ['rate<=1'];
    thresholds[`http_reqs{name:${name}}`] = ['count>=0'];
}

function scenarioOptions() {
    if (SCENARIO !== 'stress') {
        return {
            executor: 'constant-arrival-rate',
            rate: BASE_RATE,
            timeUnit: '1s',
            duration: profile.duration,
            preAllocatedVUs: MAX_IN_FLIGHT,
            maxVUs: MAX_IN_FLIGHT,
        };
    }

    const stages = [];
    profile.factors.forEach((factor, index) => {
        const target = Math.round(BASE_RATE * factor);
        stages.push({ target, duration: '10s' });
        stages.push({ target, duration: `${STEP_SECONDS - 10}s` });
        thresholds[`http_req_duration{step:${index + 1}}`] = [
            {
                threshold: 'p(95)<3000',
                abortOnFail: true,
                delayAbortEval: '20s',
            },
        ];
        thresholds[`http_req_failed{step:${index + 1}}`] = [
            {
                threshold: 'rate<0.10',
                abortOnFail: true,
                delayAbortEval: '20s',
            },
        ];
        thresholds[`http_reqs{step:${index + 1}}`] = ['count>=0'];
    });

    return {
        executor: 'ramping-arrival-rate',
        startRate: Math.round(BASE_RATE * profile.factors[0]),
        timeUnit: '1s',
        stages,
        preAllocatedVUs: MAX_IN_FLIGHT,
        maxVUs: MAX_IN_FLIGHT,
    };
}

export const options = {
    scenarios: { [SCENARIO]: scenarioOptions() },
    thresholds,
    summaryTrendStats: trendStats,
    discardResponseBodies: true,
    setupTimeout: '60s',
    noConnectionReuse: false,
};

export function setup() {
    const response = http.get(`${BASE_URL}/loadtest/tenants`, {
        responseType: 'text',
        headers: { Accept: 'application/json' },
    });
    if (response.status !== 200) {
        throw new Error(`Cannot read tenants: ${response.status}`);
    }

    const body = JSON.parse(response.body);
    const tenants = {};
    for (const tenant of body.tenants) {
        tenants[tenant.id] = {
            first: Number(tenant.first_product_id),
            count: Number(tenant.product_count),
        };
    }

    return { tenants, lastSaleAt: body.last_sale_at, startedAt: Date.now() };
}

function pick() {
    const roll = Math.random();
    let sum = 0;
    for (const [name, weight] of MIX) {
        sum += weight;
        if (roll < sum) {
            return name;
        }
    }

    return MIX[0][0];
}

function productIndex(count) {
    return Math.floor(Math.pow(Math.random(), 2) * count);
}

function pad(value, length) {
    return String(value).padStart(length, '0');
}

function isoDate(date) {
    return date.toISOString().slice(0, 10);
}

export default function (data) {
    const { tenant, register } =
        REGISTERS[Math.floor(Math.random() * REGISTERS.length)];
    const profileOfTenant = data.tenants[tenant];
    const name = pick();
    const tags = { name };
    if (SCENARIO === 'stress') {
        tags.step = String(
            Math.min(
                profile.factors.length,
                Math.floor(
                    (Date.now() - data.startedAt) / 1000 / STEP_SECONDS,
                ) + 1,
            ),
        );
    }

    const headers = {
        'X-Loadtest-Tenant': String(tenant),
        Accept: 'application/json',
    };
    const params = { headers, tags, timeout: '10s' };
    const lastDay = new Date(
        `${String(data.lastSaleAt).slice(0, 10)}T00:00:00Z`,
    );
    let response;

    if (name === 'barcode') {
        const sequence = productIndex(profileOfTenant.count) + 1;
        response = http.get(
            `${BASE_URL}/loadtest/products/search?barcode=2${pad(tenant, 5)}${pad(sequence, 7)}`,
            params,
        );
    } else if (name === 'search') {
        const noun = NOUNS[Math.floor(Math.random() * NOUNS.length)];
        response = http.get(
            `${BASE_URL}/loadtest/products/search?q=${noun.slice(0, 3)}`,
            params,
        );
    } else if (name === 'sale') {
        const items = [];
        const lines = 1 + Math.floor(Math.random() * 5);
        for (let line = 0; line < lines; line++) {
            items.push({
                product_id:
                    profileOfTenant.first + productIndex(profileOfTenant.count),
                quantity: Math.random() < 0.1 ? 2 : 1,
            });
        }
        headers['Content-Type'] = 'application/json';
        response = http.post(
            `${BASE_URL}/loadtest/sales`,
            JSON.stringify({
                register_no: register,
                payment_method: Math.random() < 0.6 ? 1 : 2,
                items,
            }),
            params,
        );
    } else if (name === 'list') {
        const page =
            Math.random() < 0.7 ? 1 : 2 + Math.floor(Math.random() * 4);
        response = http.get(`${BASE_URL}/loadtest/sales?page=${page}`, params);
    } else if (name === 'daily') {
        const day = new Date(
            lastDay.getTime() - Math.floor(Math.random() * 30) * 86400000,
        );
        response = http.get(
            `${BASE_URL}/loadtest/reports/daily?date=${isoDate(day)}`,
            params,
        );
    } else {
        const month = new Date(
            Date.UTC(
                lastDay.getUTCFullYear(),
                lastDay.getUTCMonth() - Math.floor(Math.random() * 3),
                1,
            ),
        );
        response = http.get(
            `${BASE_URL}/loadtest/reports/monthly?month=${isoDate(month).slice(0, 7)}`,
            params,
        );
    }

    check(response, {
        'status is 2xx': (r) => r.status >= 200 && r.status < 300,
    });
}

function metricRow(data, label, durationKey, failedKey, requestsKey) {
    const duration = data.metrics[durationKey];
    const failed = data.metrics[failedKey];
    if (!duration) {
        return null;
    }

    const values = duration.values;
    const count = data.metrics[requestsKey]
        ? data.metrics[requestsKey].values.count
        : null;

    return {
        label,
        count,
        p50: values.med,
        p95: values['p(95)'],
        p99: values['p(99)'],
        max: values.max,
        failed: failed ? failed.values.rate : null,
    };
}

export function handleSummary(data) {
    const seconds = data.state.testRunDurationMs / 1000;
    const rows = [];
    const overall = metricRow(
        data,
        'all',
        'http_req_duration',
        'http_req_failed',
        'http_reqs',
    );
    if (overall) {
        rows.push(overall);
    }
    for (const [name] of MIX) {
        const row = metricRow(
            data,
            name,
            `http_req_duration{name:${name}}`,
            `http_req_failed{name:${name}}`,
            `http_reqs{name:${name}}`,
        );
        if (row) {
            rows.push(row);
        }
    }
    if (SCENARIO === 'stress') {
        profile.factors.forEach((factor, index) => {
            const row = metricRow(
                data,
                `step ${index + 1} (${Math.round(BASE_RATE * factor)}/s)`,
                `http_req_duration{step:${index + 1}}`,
                `http_req_failed{step:${index + 1}}`,
                `http_reqs{step:${index + 1}}`,
            );
            if (row && row.p50 !== undefined) {
                rows.push(row);
            }
        });
    }

    const requests = data.metrics.http_reqs
        ? data.metrics.http_reqs.values.count
        : 0;
    const dropped = data.metrics.dropped_iterations
        ? data.metrics.dropped_iterations.values.count
        : 0;
    const lines = [
        `scenario=${SCENARIO} registers=${REGISTERS.length} max_in_flight=${MAX_IN_FLIGHT} base_rate=${BASE_RATE}/s duration=${seconds.toFixed(1)}s requests=${requests} throughput=${(requests / seconds).toFixed(1)}/s dropped_iterations=${dropped}`,
        'label\tcount\tp50_ms\tp95_ms\tp99_ms\tmax_ms\tfailed',
    ];
    for (const row of rows) {
        lines.push(
            [
                row.label,
                row.count,
                row.p50.toFixed(1),
                row.p95.toFixed(1),
                row.p99.toFixed(1),
                row.max.toFixed(1),
                row.failed === null ? '' : (row.failed * 100).toFixed(2) + '%',
            ].join('\t'),
        );
    }
    const text = lines.join('\n') + '\n';

    return {
        stdout: text,
        [`/results/${OUT}.txt`]: text,
        [`/results/${OUT}.json`]: JSON.stringify(
            {
                scenario: SCENARIO,
                registers: REGISTERS.length,
                baseRate: BASE_RATE,
                seconds,
                requests,
                dropped,
                rows,
            },
            null,
            2,
        ),
    };
}
