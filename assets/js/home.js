const menu = document.querySelector('.menu'), links = document.querySelector('.links');
menu.addEventListener('click', () => menu.setAttribute('aria-expanded', links.classList.toggle('open')));
links.addEventListener('click', () => { links.classList.remove('open'); menu.setAttribute('aria-expanded', false); });

if ('IntersectionObserver' in window) {
  document.documentElement.classList.add('js');
  const reveal = new IntersectionObserver(list => list.forEach(e => e.isIntersecting && e.target.classList.add('show')), { threshold: .1 });
  document.querySelectorAll('.reveal').forEach(el => reveal.observe(el));
}

// highlight the section currently on screen
const spy = new IntersectionObserver(list => list.forEach(e => {
  if (e.isIntersecting) links.querySelectorAll('a[href^="#"]').forEach(a => a.classList.toggle('active', a.hash === '#' + e.target.id));
}), { rootMargin: '-40% 0px -55% 0px' });
document.querySelectorAll('header[id], section[id], footer[id]').forEach(el => spy.observe(el));
