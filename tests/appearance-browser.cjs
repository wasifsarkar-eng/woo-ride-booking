// Local template fixtures only. Uses a temporary, isolated headless Chrome profile.
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { pathToFileURL } = require('node:url');
const { spawn } = require('node:child_process');
const assert = require('node:assert/strict');
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));

(async () => {
	const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'wrb-browser-'));
	const child = spawn('C:/Program Files/Google/Chrome/Application/chrome.exe', [
		'--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check',
		'--remote-debugging-port=0', `--user-data-dir=${profile}`,
	], { windowsHide: true, stdio: 'ignore' });
	let socket;
	try {
		const portFile = path.join(profile, 'DevToolsActivePort');
		for (let i = 0; i < 100 && !fs.existsSync(portFile); i++) await sleep(100);
		assert.ok(fs.existsSync(portFile), 'Headless Chrome did not start');
		const [port, browserPath] = fs.readFileSync(portFile, 'utf8').trim().split(/\r?\n/);
		socket = new WebSocket(`ws://127.0.0.1:${port}${browserPath}`);
		await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
		let nextId = 0;
		const pending = new Map();
		socket.onmessage = ({ data }) => {
			const message = JSON.parse(data);
			const item = pending.get(message.id);
			if (!item) return;
			pending.delete(message.id);
			clearTimeout(item.timer);
			message.error ? item.reject(new Error(message.error.message)) : item.resolve(message.result);
		};
		const send = (method, params = {}, sessionId) => new Promise((resolve, reject) => {
			const id = ++nextId;
			const timer = setTimeout(() => { pending.delete(id); reject(new Error(`Timeout: ${method}`)); }, 15000);
			pending.set(id, { resolve, reject, timer });
			socket.send(JSON.stringify({ id, method, params, sessionId }));
		});
		for (const [name, file, width, height] of [
			['desktop', 'wrb-preview.html', 1440, 1150],
			['mobile', 'wrb-preview-route.html', 390, 1500],
			['small-mobile', 'wrb-preview-route.html', 320, 1500],
			['light-enquiry', 'wrb-preview-light.html', 1280, 1350],
		]) {
			const { targetId } = await send('Target.createTarget', { url: 'about:blank' });
			const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
			await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 600 }, sessionId);
			await send('Page.navigate', { url: pathToFileURL(path.join(os.tmpdir(), file)).href }, sessionId);
			for (let i = 0; i < 50; i++) {
				const { result } = await send('Runtime.evaluate', { expression: 'document.readyState' }, sessionId);
				if (result.value === 'complete') break;
				await sleep(100);
			}
			await sleep(400);
			const { result } = await send('Runtime.evaluate', { expression: `JSON.stringify({width:innerWidth,scroll:document.documentElement.scrollWidth,panel:getComputedStyle(document.querySelector('.wrb-step')).backgroundColor,hidden:[...document.querySelectorAll('[hidden]')].every(el=>getComputedStyle(el).display==='none')})` }, sessionId);
			const metrics = JSON.parse(result.value);
			assert.equal(metrics.width, width, 'Wrong emulated viewport');
			assert.ok(metrics.scroll <= width, `${name}: horizontal overflow (${metrics.scroll} > ${width})`);
			assert.equal(metrics.hidden, true, 'Hidden booking fields became visible');
			assert.equal(metrics.panel, name === 'light-enquiry' ? 'rgb(255, 253, 249)' : 'rgb(25, 23, 21)');
			const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }, sessionId);
			fs.writeFileSync(path.join(os.tmpdir(), `wrb-${name}.png`), Buffer.from(shot.data, 'base64'));
			console.log(`PASS: ${name} ${width}px, no overflow, expected palette, hidden fields preserved`);
			await send('Target.closeTarget', { targetId });
		}
		await send('Browser.close');
	} finally {
		socket?.close();
		child.kill();
	}
})().catch(error => { console.error(error); process.exitCode = 1; });
