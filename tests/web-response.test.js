// SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
// SPDX-License-Identifier: AGPL-3.0-or-later

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../index.web.php'), 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];

function updater() {
	const elements = new Map();
	const requests = [];
	function element(id) {
		if (!elements.has(id)) {
			const classes = new Set(id === 'retryUpdateButton' ? ['hidden'] : []);
			const output = { innerHTML: '', classList: { add() {}, remove() {} } };
			elements.set(id, {
				value: id === 'updater-step-start' ? '0' : 'secret',
				classList: {
					add: value => classes.add(value),
					remove: value => classes.delete(value),
					contains: value => classes.has(value),
				},
				getElementsByClassName: () => [output],
				output,
			});
		}
		return elements.get(id);
	}
	function XMLHttpRequest() {
		this.open = () => {};
		this.setRequestHeader = () => {};
		this.send = () => requests.push(this);
		this.respond = (status, body, statusText = '') => {
			this.status = status;
			this.statusText = statusText;
			this.responseText = body;
			this.onload();
		};
	}
	const context = {
		XMLHttpRequest,
		document: { getElementById: element },
		window: { location: { href: 'https://example.test/updater/' }, addEventListener() {}, removeEventListener() {} },
	};
	vm.runInNewContext(script, context);
	return { context, element, requests };
}

test('successful step proceeds exactly once and structured file errors remain lists', () => {
	const { context, element, requests } = updater();
	context.startUpdate();
	requests[0].respond(200, '  {"proceed":true}  ');
	assert.equal(requests.length, 2);
	assert.equal(element('step-check-files').classList.contains('passed-step'), true);
	assert.equal(element('step-check-files').classList.contains('failed-step'), false);

	requests[1].respond(500, JSON.stringify({ proceed: false, response: ['<private>'] }));
	assert.match(element('step-check-permissions').output.innerHTML, /places can not be written to/);
	assert.match(element('step-check-permissions').output.innerHTML, /&lt;private&gt;/);
	assert.equal(element('step-check-permissions').classList.contains('failed-step'), true);
	assert.equal(requests.length, 2);
});

test('structured string errors are displayed without absent or empty details', () => {
	const { context, element, requests } = updater();
	context.performStep(3, context.performStepCallbacks[3]);
	requests[0].respond(500, JSON.stringify({ proceed: false, response: 'Cannot <write>' }));
	assert.equal(element('step-backup').output.innerHTML, 'Cannot &lt;write&gt;');
	assert.equal(element('retryUpdateButton').classList.contains('hidden'), false);
	assert.equal(context.errorResponse({ response: 'Error', detailedResponseText: '' }), 'Error');
	assert.match(context.errorResponse({ response: 'Error', detailedResponseText: '<trace>' }), /&lt;trace&gt;/);
});

test('structured unexpected-file errors remain lists on step one', () => {
	const { context, element, requests } = updater();
	context.startUpdate();
	requests[0].respond(500, JSON.stringify({ proceed: false, response: ['extra.php'] }));
	assert.match(element('step-check-files').output.innerHTML, /Unknown files detected/);
	assert.match(element('step-check-files').output.innerHTML, /<li>extra\.php<\/li>/);
});

test('invalid JSON and invalid response shapes report escaped details', () => {
	for (const body of ['{broken', 'null', '[]', '{}', '{"proceed":false,"response":{}}']) {
		const { context, element, requests } = updater();
		context.startUpdate();
		requests[0].respond(200, body);
		assert.match(element('step-check-files').output.innerHTML, /unexpected response/i);
		assert.match(element('step-check-files').output.innerHTML, /Show detailed response/);
		assert.equal(element('retryUpdateButton').classList.contains('hidden'), true);
		assert.equal(requests.length, 1);
	}
});

test('callback exceptions are not mistaken for JSON parsing errors', () => {
	const { context, requests } = updater();
	context.performStep(3, () => { throw new Error('callback failed'); });
	assert.throws(() => requests[0].respond(200, '{"proceed":true}'), /callback failed/);
	assert.equal(requests.length, 1);
});

test('a gateway timeout reports status, escapes details and requires a reload', () => {
	const { context, element, requests } = updater();
	context.startUpdate();
	requests[0].respond(504, '<gateway timeout>', 'Gateway Timeout');
	assert.match(element('step-check-files').output.innerHTML, /504 Gateway Timeout/);
	assert.match(element('step-check-files').output.innerHTML, /&lt;gateway timeout&gt;/);
	assert.match(element('step-check-files').output.innerHTML, /Reload this page to check its status/);
	assert.equal(element('retryUpdateButton').classList.contains('hidden'), true);
	assert.equal(requests.length, 1);
});

test('an HTTP error cannot be treated as a successful step', () => {
	const { context, element, requests } = updater();
	context.startUpdate();
	requests[0].respond(500, '{"proceed":true}');
	assert.match(element('step-check-files').output.innerHTML, /HTTP status.*500/);
	assert.equal(requests.length, 1);
});

test('network failures are reported once and require a reload', () => {
	const { context, element, requests } = updater();
	context.startUpdate();
	const request = requests[0];
	request.readyState = 4;
	request.status = 0;
	if (request.onreadystatechange) request.onreadystatechange();
	request.onerror();
	const output = element('step-check-files').output.innerHTML;
	assert.equal((output.match(/Network error/g) || []).length, 1);
	assert.match(output, /Reload this page to check its status/);
	assert.doesNotMatch(output, /HTTP status/);
	assert.equal(element('retryUpdateButton').classList.contains('hidden'), true);
	assert.equal(requests.length, 1);
});

test('an empty structured error still provides an explanation', () => {
	const { context, element, requests } = updater();
	context.performStep(3, context.performStepCallbacks[3]);
	requests[0].respond(500, '{"proceed":false,"response":""}');
	assert.match(element('step-backup').output.innerHTML, /without a message/);
});
