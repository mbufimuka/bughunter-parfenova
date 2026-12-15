const toggle = document.querySelector('#theme');
function setTheme(dark) {
  document.body.classList.toggle('dark', dark);
  toggle.textContent = dark ? 'Светлая тема' : 'Тёмная тема';
  toggle.setAttribute('aria-pressed', String(dark));
}
try { setTheme(localStorage.getItem('bughunter-theme') === 'dark'); }
catch { setTheme(false); }
toggle.addEventListener('click', () => {
  const dark = !document.body.classList.contains('dark');
  setTheme(dark);
  try { localStorage.setItem('bughunter-theme', dark ? 'dark' : 'light'); } catch {}
});
