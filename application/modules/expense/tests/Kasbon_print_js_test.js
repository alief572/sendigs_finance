const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../../../..');
const watchdog = setTimeout(() => {
    console.error('Kasbon print tests timed out waiting for readiness');
    process.exit(1);
}, 5000);

class Element {
    constructor(tag) {
        this.tagName = tag;
        this.children = [];
        this.style = {};
        this.listeners = {};
        this.attributes = {};
    }
    appendChild(child) { this.children.push(child); return child; }
    setAttribute(key, value) { this.attributes[key] = value; }
    getAttribute(key) { return this.attributes[key]; }
    addEventListener(name, callback) { this.listeners[name] = callback; }
    remove() { this.removed = true; }
    getContext() { return {}; }
    querySelector() { return this.notice; }
    querySelectorAll() { return this.children.filter(child => child.className === 'kasbon-pdf-page'); }
}

async function run({ documents = [], images = [], missingLibrary = false } = {}) {
    const events = [];
    const status = new Element('p');
    const wrappers = documents.map((pages, index) => {
        const element = new Element('div');
        element.attributes['data-pdf-url'] = 'file-' + index + '.pdf';
        element.notice = new Element('p');
        return element;
    });
    const document = {
        readyState: 'complete',
        getElementById: id => id === 'kasbon-print-status' ? status : null,
        querySelectorAll: selector => selector === '.kasbon-pdf-attachment' ? wrappers : images,
        createElement: tag => new Element(tag),
        currentScript: { getAttribute: () => '/assets/js/pdfjs/pdf.worker.min.js' }
    };
    let printed = 0;
    let resolvePrint;
    const printedPromise = new Promise(resolve => { resolvePrint = resolve; });
    const context = {
        document,
        window: { print: () => { printed++; events.push('print'); resolvePrint(); } },
        requestAnimationFrame: callback => setImmediate(callback),
        pdfjsLib: missingLibrary ? undefined : {
            GlobalWorkerOptions: {},
            getDocument: url => ({ promise: (async () => {
                const index = Number(url.match(/file-(\d+)/)[1]);
                if (documents[index] instanceof Error) throw documents[index];
                return {
                    numPages: documents[index].length,
                    getPage: async pageNumber => {
                        const [width, height] = documents[index][pageNumber - 1];
                        return {
                            getViewport: ({ scale }) => ({ width: width * scale, height: height * scale }),
                            render: () => ({ promise: new Promise((resolve, reject) => setImmediate(() => {
                                events.push(index + ':' + pageNumber);
                                if (width === -1) reject(new Error('render failed')); else resolve();
                            })) }),
                            cleanup() {}
                        };
                    },
                    destroy: async () => { events.push('destroy:' + index); }
                };
            })() })
        }
    };
    vm.createContext(context);
    vm.runInContext(fs.readFileSync(path.join(root, 'assets/js/kasbon-print.js'), 'utf8'), context);
    return { wrappers, status, events, context, printedPromise, printed: () => printed };
}

async function settle() {
    for (let i = 0; i < 30; i++) await new Promise(resolve => setImmediate(resolve));
}

(async () => {
    for (const name of ['kasbon_pr_stok_print.php', 'kasbon_pr_asset_print.php']) {
    const view = fs.readFileSync(path.join(root, 'application/modules/expense/views/' + name), 'utf8');
        assert.doesNotMatch(view, /<iframe/, name + ': ' + 'PDF tidak boleh lagi lewat iframe (toolbar viewer browser)');
        assert.doesNotMatch(view, /<script>\s*window\.print\(\);\s*<\/script>/, 'cetak tidak boleh dipanggil sebelum lampiran siap');
        assert.doesNotMatch(view, /<button/, 'tanpa kontrol cetak');
        assert.match(view, /size:\s*A4 portrait/);
        assert.match(view, /margin:\s*10mm/);
        assert.match(view, /break-before:\s*page/);
        assert.match(view, /break-inside:\s*avoid/);
        assert.match(view, /htmlspecialchars\(base_url\('assets\/expense\/' \. \$doc_file\)/);
        assert.match(view, /\$kasbon->doc_file \?\? ''/);
        assert.match(view, /\$kasbon->doc_file_2 \?\? ''/);
        assert.match(view, /assets\/js\/pdfjs\/pdf\.min\.js/);
        assert.match(view, /assets\/js\/kasbon-print\.js/);

    }
    assert.ok(fs.existsSync(path.join(root, 'assets/js/pdfjs/pdf.min.js')));
    assert.ok(fs.existsSync(path.join(root, 'assets/js/pdfjs/pdf.worker.min.js')));

    const mixed = await run({ documents: [[[595, 842], [842, 595]], [[400, 1000]]] });
    assert.equal(mixed.printed(), 0, 'must wait for render');
    await mixed.printedPromise;
    await settle();
    assert.deepEqual(mixed.events.filter(event => /^\d/.test(event)), ['0:1', '0:2', '1:1']);
    assert.equal(mixed.wrappers[0].children.length, 2);
    assert.equal(mixed.printed(), 1, 'dicetak tepat sekali');
    for (const wrapper of mixed.wrappers) {
        for (const page of wrapper.children) {
            const canvas = page.children[0];
            const width = parseFloat(canvas.style.width);
            const height = parseFloat(canvas.style.height);
            assert.ok(width <= 190 && height <= 276);
            assert.ok(Math.abs(width / height - canvas.width / canvas.height) < 0.002);
        }
    }
    assert.equal(mixed.status.textContent, undefined, 'tidak ada pesan saat sukses');

    const image = new Element('img');
    image.complete = false;
    const waiting = await run({ images: [image] });
    await settle();
    assert.equal(waiting.printed(), 0, 'must wait for images');
    image.naturalWidth = 600;
    image.listeners.load();
    await waiting.printedPromise;

    const brokenImage = new Element('img');
    const broken = await run({ images: [brokenImage] });
    brokenImage.listeners.error(new Error('404'));
    await settle();
    assert.equal(broken.printed(), 0);
    assert.match(broken.status.textContent, /gagal/i);

    const complete = await run({ images: [Object.assign(new Element('img'), { complete: true, naturalWidth: 800 })] });
    await complete.printedPromise;

    const empty = await run();
    await empty.printedPromise;
    assert.equal(empty.printed(), 1);

    for (const options of [
        { documents: [new Error('corrupt or password protected')] },
        { documents: [[[595, 842]]], missingLibrary: true },
        { documents: [[[595, 842], [-1, 842]]] },
        { images: [Object.assign(new Element('img'), { complete: true, naturalWidth: 0 })] }
    ]) {
        const failed = await run(options);
        await settle();
        assert.equal(failed.printed(), 0, 'failure must suppress automatic print');
        assert.match(failed.status.textContent, /gagal/i);
        if (failed.wrappers.length) {
            assert.ok(failed.wrappers[0].notice.children.some(child => child.tagName === 'a'));
            assert.ok(failed.wrappers[0].children.every(child => child.removed), 'remove partial PDF pages');
        }
    }
    console.log('Kasbon print tests passed: no iframe/toolbar, wait for render, A4 fit, ordering, single print and failure handling');
})().catch(error => { console.error(error); process.exitCode = 1; }).finally(() => clearTimeout(watchdog));
