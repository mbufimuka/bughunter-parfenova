// Снимки карточек на временной базе. Нужен Playwright и Chromium.
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const { spawn, spawnSync } = require('node:child_process');
const root = __dirname;
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'bughunter-pr18-'));
const env = { ...process.env, BUGHUNTER_DB: path.join(temp, 'capture.db') };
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
    const page = await browser.newPage({ viewport: { width: 1100, height: 850 } });
    const shot = name => page.screenshot({ path: path.join(out, name + '.png'), fullPage: true });
    await page.goto(base + '/?page=register');
    await page.locator('#name').fill('Анна Миронова');
    await page.locator('#email').fill('anna@example.test');
    await page.locator('#password').fill('DemoPassword123');
    await page.getByRole('button', { name: 'Зарегистрироваться' }).click();
    await page.locator('#email').fill('anna@example.test');
    await page.locator('#password').fill('DemoPassword123');
    await page.getByRole('button', { name: 'Войти', exact: true }).click();
    await page.goto(base + '/?page=project-create');
    await page.locator('#code').fill('BH-01');
    await page.locator('#name').fill('Учебный портал');
    await page.getByRole('button', { name: 'Сохранить' }).click();
    await page.goto(base + '/?page=bug-create');
    await page.locator('#title').fill('Ошибка входа');
    await page.locator('#description').fill('Форма входа не принимает корректный email.');
    await page.locator('#steps').fill('Открыть форму и ввести email и пароль.');
    await page.locator('#expected_result').fill('Открывается личный кабинет.');
    await page.locator('#actual_result').fill('Сообщение об ошибке.');
    await page.locator('#priority').selectOption('High');
    await page.getByRole('button', { name: 'Сохранить' }).click();
    await page.getByRole('heading', { name: 'Ошибка входа' }).waitFor();
    await page.locator('#status').selectOption('Review');
    await shot('01-status');
    await page.getByRole('button', { name: 'Сохранить статус' }).click();
    await page.locator('#comment').fill('Ошибка воспроизводится при входе.');
    await page.getByRole('button', { name: 'Добавить комментарий' }).click();
    await page.getByText('Ошибка воспроизводится при входе.').waitFor();
    await shot('02-kommentarii-istoriya');

  } finally {
    if (browser) await browser.close();
    if (server && server.exitCode === null) {
      server.kill();
      await new Promise(resolve => server.once('exit', resolve));
    }
    fs.rmSync(temp, { recursive: true, force: true });
  }
}
main().catch(error => { console.error(error); process.exitCode = 1; });
