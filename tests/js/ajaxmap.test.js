// The JavaScript client against the real PHP server: a fake XMLHttpRequest runs
// tests/js/server.php for each request. Run with: node --test tests/js
'use strict';

const test = require('node:test');
const assert = require('node:assert');
const path = require('node:path');
const {execFileSync} = require('node:child_process');
const {ajaxmap} = require('../../src/ajaxmap.js');

const requests = [];
let session = false;

class FakeXMLHttpRequest {
    constructor() { this.headers = {}; this.responseText = ''; }
    open(method, url, async) { this.method = method; this.url = url; this.async = async; }
    setRequestHeader(name, value) { this.headers[name.toLowerCase()] = value; }
    send(body) {
        const request = {
            method: this.method,
            query: this.url.includes('?') ? this.url.slice(this.url.indexOf('?') + 1) : '',
            contentType: this.headers['content-type'],
            header: this.headers['x-ajaxmap'],
            body: body || '',
            session,
        };
        requests.push({request, async: this.async});
        const out = JSON.parse(execFileSync('php', [path.join(__dirname, 'server.php')], {input: JSON.stringify(request)}).toString());
        if (out.loggedIn) { session = true; }
        this.status = out.status;
        this.responseText = out.body;
    }
}
global.XMLHttpRequest = FakeXMLHttpRequest;

test('the mapping builds functions, class objects and data', () => {
    const client = new ajaxmap('server.php');
    assert.strictEqual(typeof client['divengine\\tests\\sum'], 'function');
    assert.strictEqual(typeof client['divengine\\tests\\Encryption'].getMd5, 'function');
    assert.strictEqual(client.Server_Description, 'An example');
    // the data of a class joins its object
    assert.deepStrictEqual(client['divengine\\tests\\Encryption'].algorithms, ['md5']);
    assert.strictEqual(requests.at(-1).request.method, 'GET');
});

test('calls are synchronous JSON posts with the header', () => {
    const client = new ajaxmap('server.php');
    assert.strictEqual(client['divengine\\tests\\sum'](2, 3), 5);
    const last = requests.at(-1);
    assert.strictEqual(last.async, false);
    assert.strictEqual(last.request.method, 'POST');
    assert.match(last.request.contentType, /^application\/json/);
    assert.strictEqual(last.request.header, '2');
    assert.deepStrictEqual(JSON.parse(last.request.body), {args: {a: 2, b: 3}});
});

test('a static method, and complex parameters', () => {
    const client = new ajaxmap('server.php');
    assert.strictEqual(client['divengine\\tests\\Encryption'].getMd5('x'), '9dd4e461268c8034f5c8564e155c67a6');
    assert.strictEqual(client['divengine\\tests\\describe']({value: [1, 2]}), 'array');
});

test('a string that looks serialized stays a string', () => {
    const client = new ajaxmap('server.php');
    assert.strictEqual(client['divengine\\tests\\describe']({value: 'O:11:"ArrayObject":0:{}'}), 'string');
});

test('a refused call returns its constant, as in 1.x', () => {
    session = false;
    const client = new ajaxmap('server.php');
    assert.strictEqual(client.secret(), 'DIV_AJAX_MAPPING_ACCESS_DENIED_USER');
    assert.strictEqual(client.call('server.php', 'system', {command: 'id'}), 'DIV_AJAX_MAPPING_METHOD_NOT_EXISTS');
});

test('login sends the credentials in the body, then the secret is reachable', () => {
    session = false;
    const client = new ajaxmap('server.php');
    assert.strictEqual(client.__login('demo', 'wrong'), 'DIV_AJAX_MAPPING_LOGIN_FAILED');
    const last = requests.at(-1);
    assert.strictEqual(last.request.query, 'login');
    assert.deepStrictEqual(JSON.parse(last.request.body), {username: 'demo', password: 'wrong'});

    assert.strictEqual(client.__login('demo', 'demo'), 'DIV_AJAX_MAPPING_LOGIN_SUCCESSFUL');
    assert.strictEqual(client.secret(), 'the secret');
    session = false;
});

test('the client never evaluates what the server sends', () => {
    const source = require('node:fs').readFileSync(path.join(__dirname, '../../src/ajaxmap.js'), 'utf8');
    assert.ok(!/\beval\s*\(/.test(source));
    assert.ok(!/new Function\s*\(/.test(source));
});

