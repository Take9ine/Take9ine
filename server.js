require('dotenv').config();

const http = require('node:http');
const mysql = require('mysql2/promise');

function requiredEnvironment(name) {
    const value = process.env[name];

    if (!value || value.trim() === '') {
        throw new Error(`${name} is required`);
    }

    return value;
}

function databaseSslConfig(host) {
    const sslSetting = process.env.DB_SSL;
    const shouldUseSsl =
        sslSetting === undefined
            ? !['localhost', '127.0.0.1', '::1'].includes(host)
            : sslSetting.toLowerCase() === 'true';

    if (!shouldUseSsl) {
        return undefined;
    }

    return {
        minVersion: 'TLSv1.2',
        rejectUnauthorized:
            process.env.DB_SSL_REJECT_UNAUTHORIZED !== 'false',
    };
}

const databaseHost = requiredEnvironment('DB_HOST');
const databasePort = Number(process.env.DB_PORT || '4000');

if (!Number.isInteger(databasePort) || databasePort < 1 || databasePort > 65535) {
    throw new Error('DB_PORT must be a valid TCP port');
}

const databasePool = mysql.createPool({
    host: databaseHost,
    port: databasePort,
    database: requiredEnvironment('DB_NAME'),
    user: requiredEnvironment('DB_USER'),
    password: process.env.DB_PASSWORD || '',
    ssl: databaseSslConfig(databaseHost),
    waitForConnections: true,
    connectionLimit: 10,
    queueLimit: 0,
});

function sendJson(response, statusCode, payload) {
    response.writeHead(statusCode, {
        'Content-Type': 'application/json; charset=utf-8',
        'Cache-Control': 'no-store',
    });
    response.end(JSON.stringify(payload));
}

async function databaseHealth() {
    const [rows] = await databasePool.query('SELECT 1 AS ok');

    if (!rows[0] || rows[0].ok !== 1) {
        throw new Error('TiDB health query returned an unexpected result');
    }
}

const server = http.createServer(async (request, response) => {
    const url = new URL(request.url || '/', `http://${request.headers.host || 'localhost'}`);

    if (request.method === 'GET' && url.pathname === '/api/health') {
        try {
            await databaseHealth();
            sendJson(response, 200, { status: 'ok', database: 'TiDB' });
        } catch (error) {
            console.error('TiDB health check failed:', error);
            sendJson(response, 503, {
                status: 'error',
                database: 'TiDB unavailable',
            });
        }
        return;
    }

    sendJson(response, 404, { status: 'error', message: 'Not found' });
});

async function start() {
    try {
        await databaseHealth();
    } catch (error) {
        console.error('Could not connect to TiDB:', error);
        await databasePool.end();
        process.exitCode = 1;
        return;
    }

    const host = process.env.HOST || '0.0.0.0';
    const port = Number(process.env.PORT || '3000');

    if (!Number.isInteger(port) || port < 1 || port > 65535) {
        console.error('PORT must be a valid TCP port');
        await databasePool.end();
        process.exitCode = 1;
        return;
    }

    server.listen(port, host, () => {
        console.log(`Node server listening at http://${host}:${port}`);
    });
}

async function shutdown() {
    server.close(async () => {
        await databasePool.end();
    });
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);

start();
