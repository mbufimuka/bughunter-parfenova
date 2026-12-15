// Снимки для отчёта. Нужны playwright и установленный Chromium или Chrome.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn, spawnSync } = require('node:child_process');
const root = __dirname;
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'bughunter-pr16-'));
const env = { ...process.env, BUGHUNTER_DB: path.join(temp, 'capture.db') };
const out = path.join(root, 'screenshots');
fs.mkdirSync(out, { recursive: true });
function php(args) {
  const result = spawnSync('php', args, { cwd: root, env, encoding: 'utf8' });
  if (result.status !== 0) throw Error(result.stderr || result.error || 'PHP failed');
  return result.stdout;
}
async function main() {
  let browser, server;
  try {
    php(['init.php']);
    const port = await new Promise(resolve => {
      const socket = net.createServer();
      socket.listen(0, '127.0.0.1', () => {
        const port = socket.address().port;
        socket.close(() => resolve(port));
      });
    });
    const base = 'http://127.0.0.1:' + port;
    server = spawn('php', ['-S', '127.0.0.1:' + port, 'router.php'], { cwd: root, env, stdio: 'ignore' });
    for (let i = 0; i < 100; i++) {
      try { await fetch(base); break; } catch { await new Promise(r => setTimeout(r, 50)); }
    }
    browser = await chromium.launch({ headless: true, ...(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {}) });
    const context = await browser.newContext({ viewport: { width: 1100, height: 700 }, deviceScaleFactor: 1 });
    const page = await context.newPage();
    const shot = name => page.screenshot({ path: path.join(out, name + '.png') });
    async function registerAndLogin(p, email, name) {
      await p.goto(base + '/?page=register');
      await p.locator('#name').fill(name);
      await p.locator('#email').fill(email);
      await p.locator('#password').fill('DemoPassword123');
      await p.getByRole('button', { name: 'Зарегистрироваться' }).click();
      await p.locator('#email').fill(email);
      await p.locator('#password').fill('DemoPassword123');
      await p.getByRole('button', { name: 'Войти', exact: true }).click();
      await p.getByRole('heading', { name: 'Проекты', exact: true }).waitFor();
    }
    await registerAndLogin(page, 'owner@example.test', 'Анна Миронова');
    await page.goto(base + '/?page=project-create');
    await page.locator('#code').fill('BH-01');
    await page.locator('#name').fill('Учебный портал');
    await page.locator('#description').fill('Проверка личного кабинета и учебных материалов.');
    await shot('02-create');
    await page.getByRole('button', { name: 'Сохранить' }).click();
    await page.getByRole('heading', { name: 'Учебный портал' }).waitFor();
    await page.goto(base + '/?page=projects');
    await shot('03-list');
    await page.getByRole('link', { name: 'Изменить' }).click();
    await page.locator('#name').fill('Учебный портал, редакция');
    await shot('04-edit');
    await page.getByRole('button', { name: 'Сохранить' }).click();
    await page.getByRole('heading', { name: 'Учебный портал, редакция' }).waitFor();
    await page.getByRole('link', { name: 'Удалить' }).click();
    await page.getByRole('heading', { name: 'Удаление проекта' }).waitFor();
    await shot('05-delete');
    const second = await browser.newContext({ viewport: { width: 1100, height: 700 } });
    const other = await second.newPage();
    await registerAndLogin(other, 'other@example.test', 'Другой пользователь');
    await page.goto(base + '/?page=projects');
    const href = await page.getByRole('link', { name: 'Учебный портал, редакция' }).getAttribute('href');
    const id = new URL(href, base).searchParams.get('id');
    await page.goto(base + '/?page=bug-create');
    await page.locator('#title').fill('Ошибка входа');
    await page.getByRole('button', { name: 'Создать', exact: true }).click();
    await page.getByRole('heading', { name: 'Дефекты' }).waitFor();
    await other.goto(base + '/?page=project-edit&id=' + id);
    await other.getByRole('alert').waitFor();
    await other.screenshot({ path: path.join(out, '06-permissions.png') });
    const data = JSON.parse(php(['inspect.php']));
    const files = fs.readdirSync(root).sort().join('\n');
    const escape = s => String(s).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
    const diagnostic = await context.newPage();
    const css = '<style>body{font:18px Arial;background:#edf5fc;color:#23384a;padding:35px}main{background:white;padding:25px;border:1px solid #c9ddec;border-radius:10px}h1{color:#174c78}td,th{padding:10px;text-align:left;border-bottom:1px solid #c9ddec}table{border-collapse:collapse}pre{line-height:1.5}</style>';
    await diagnostic.setContent(css + '<main><h1>Структура каталога pr16</h1><pre>' + escape(files) + '</pre></main>');
    await diagnostic.screenshot({ path: path.join(out, '00-files.png') });
    await diagnostic.setContent(css + '<main><h1>SQLite · projects</h1><table><tr><th>Поле</th><th>Тип</th><th>PK</th><th>NOT NULL</th></tr>' +
      data.columns.map(c => '<tr><td>' + escape(c.name) + '</td><td>' + escape(c.type) + '</td><td>' + c.pk + '</td><td>' + c.notnull + '</td></tr>').join('') +
      '</table><p>Внешние ключи: ' + data.foreign_keys.map(k => escape(k.from + ' → ' + k.table + '.' + k.to)).join(', ') + '</p></main>');
    await diagnostic.screenshot({ path: path.join(out, '01-schema.png') });
    await second.close();
    await context.close();
  } finally {
    if (browser) await browser.close();
    if (server) { server.kill(); await new Promise(resolve => server.once('exit', resolve)); }
    fs.rmSync(temp, { recursive: true, force: true });
  }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
