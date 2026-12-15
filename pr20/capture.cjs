// Снимки демонстрационной базы. Требуются playwright-core и установленный Chrome.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright-core');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn, spawnSync } = require('node:child_process');
const root = __dirname;
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'bughunter-pr20-'));
const env = { ...process.env, BUGHUNTER_DB: path.join(temp, 'demo.db') };
const out = path.join(root, 'screenshots');
fs.mkdirSync(out, { recursive: true });

async function main() {
  let browser, server;
  try {
    const init = spawnSync('php', ['init.php'], { cwd: root, env, encoding: 'utf8' });
    if (init.status !== 0) throw Error(init.stderr);
    const port = await new Promise(resolve => {
      const socket = net.createServer();
      socket.listen(0, '127.0.0.1', () => {
        const n = socket.address().port;
        socket.close(() => resolve(n));
      });
    });
    const base = 'http://127.0.0.1:' + port;
    server = spawn('php', ['-S', '127.0.0.1:' + port, 'router.php'], { cwd: root, env, stdio: 'ignore' });
    for (let i=0; i<100; i++) {
      try { await fetch(base); break; } catch { await new Promise(r => setTimeout(r, 50)); }
    }
    browser = await chromium.launch({ executablePath: process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe' });
    const page = await browser.newPage({ viewport: { width: 1100, height: 850 } });
    const shot = name => page.screenshot({ path: path.join(out, name + '.png'), fullPage: true });
    await page.goto(base + '/?page=register');
    await page.locator('#name').fill('Дарья Парфёнова');
    await page.locator('#email').fill('demo@example.test');
    await page.locator('#password').fill('DemoPassword123');
    await page.getByRole('button', { name: 'Зарегистрироваться' }).click();
    const role = spawnSync('php', ['set-role.php', 'demo@example.test', 'admin'], { cwd: root, env });
    if (role.status !== 0) throw Error('Не удалось назначить роль');
    await page.locator('#email').fill('demo@example.test');
    await page.locator('#password').fill('DemoPassword123');
    await page.getByRole('button', { name: 'Войти', exact: true }).click();
    await page.goto(base + '/?page=project-create');
    await page.locator('#code').fill('BH-20');
    await page.locator('#name').fill('Учебный портал');
    await page.getByRole('button', { name: 'Сохранить' }).click();
    for (const [title, priority] of [['Ошибка входа', 'High'], ['Сбой поиска', 'Medium'], ['Подпись кнопки', 'Low']]) {
      await page.goto(base + '/?page=bug-create');
      await page.locator('#title').fill(title);
      await page.locator('#description').fill('Проверка интерфейса учебного портала.');
      await page.locator('#steps').fill('Открыть страницу и повторить действие.');
      await page.locator('#expected_result').fill('Действие выполнено.');
      await page.locator('#actual_result').fill('Отображается ошибка.');
      await page.locator('#priority').selectOption(priority);
      await page.getByRole('button', { name: 'Сохранить' }).click();
      await page.getByRole('heading', { name: title }).waitFor();
    }
    await page.goto(base + '/?page=bugs');
    await shot('01-spisok-defektov');
    await page.goto(base + '/?page=bug-view&id=1');
    await page.locator('#status').selectOption('Review');
    await page.getByRole('button', { name: 'Сохранить статус' }).click();
    await page.locator('#comment').fill('Дефект передан на проверку.');
    await page.getByRole('button', { name: 'Добавить комментарий' }).click();
    await page.getByText('Дефект передан на проверку.').waitFor();
    await shot('02-istoriya');
    await page.goto(base + '/?page=dashboard');
    await shot('03-dashboard');
    await page.goto(base + '/?page=audit');
    await page.getByRole('heading', { name: 'Итоговое тестирование' }).waitFor();
    await page.screenshot({ path: path.join(out, '04-audit.png') });
  } finally {
    if (browser) await browser.close();
    if (server && server.exitCode === null) {
      const stopped = new Promise(resolve => server.once('exit', resolve));
      server.kill();
      await stopped;
    }
    fs.rmSync(temp, { recursive: true, force: true, maxRetries: 5, retryDelay: 100 });
  }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
