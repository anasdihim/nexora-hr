const assert = require('node:assert/strict');
const http = require('node:http');
const { spawn } = require('node:child_process');
const attempts = new Map();
const server = http.createServer(async (req, res) => {
    let data = '';
    for await (const chunk of req) data += chunk;
    const { id, params } = JSON.parse(data);
    const model = params.args[3];
    const tries = (attempts.get(model) ?? 0) + 1;
    attempts.set(model, tries);
    if (model !== 'ready' && tries === 1) {
        res.writeHead(429, { 'Retry-After': model === 'long' ? '60' : '1' }).end();
        return;
    }
    res.writeHead(200, { 'Content-Type': 'application/json' }).end(JSON.stringify({ id, result: model }));
});
server.listen(0, '127.0.0.1', () => {
    const php = `require 'app/Odoo.php';
        $o = new Portal\\Odoo($argv[1], 'fixture');
        if ($o->call('read', 'search_read') !== 'read') exit(2);
        $result = $o->readTogether(['first' => ['ready','search_read',[],[]], 'second' => ['slow','search_count',[],[]]]);
        if ($result !== ['first'=>'ready','second'=>'slow']) exit(3);
        foreach (['write'=>'create', 'long'=>'search_count'] as $model=>$method) {
            try { $o->call($model, $method); exit(4); }
            catch (Portal\\OdooError $e) { if ($e->kind !== 'rate_limit') exit(5); }
        }`;
    const child = spawn(process.argv[2] || 'php', ['-d', 'zend.exception_ignore_args=1', '-r', php, 'http://127.0.0.1:' + server.address().port], {stdio:'inherit'});
    child.once('error', e => { console.error(e.message); process.exitCode = 1; server.close(); });
    child.once('exit', code => {
        server.close();
        assert.equal(code, 0, 'Reads must recover, writes must not retry, and long server delays must be respected');
        assert.deepEqual(Object.fromEntries(attempts), {read:2, ready:1, slow:2, write:1, long:1});
        console.log('Odoo rate-limit fixture passed');
    });
});
