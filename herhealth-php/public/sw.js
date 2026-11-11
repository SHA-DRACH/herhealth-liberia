/* HerHealth service worker — works offline (sections 14 and 29).
   - Pages: network first; without internet the saved copy is shown (lessons, Learn, Listen, Help, Emergency, Ask).
   - The Ask page is only an empty shell: questions and answers are created on the phone and never cached.
   - The API, admin and language switch are never cached; the offline library is stored by offline.js. */
const VERSION = "hh-shell-v3";
const SCOPE = self.registration.scope;
const SHELL = ["", "learn", "listen", "help", "emergency", "privacy", "offline", "ask", "assets/css/app.css", "assets/js/app.js",
  "assets/js/offline.js", "assets/vendor/aos.css", "assets/vendor/aos.js", "icon.svg", "manifest.webmanifest"].map((p) => new URL(p, SCOPE).href);

self.addEventListener("install", (e) => {
  e.waitUntil(caches.open(VERSION).then((c) => Promise.allSettled(SHELL.map((u) => c.add(u)))).then(() => self.skipWaiting()));
});
self.addEventListener("activate", (e) => {
  e.waitUntil(caches.keys().then((ks) => Promise.all(ks.filter((k) => k.startsWith("hh-shell-") && k !== VERSION).map((k) => caches.delete(k))))
    .then(() => self.clients.claim()));
});

const NEVER = /\/(api|admin|welcome|language|install\.php|reset-admin\.php)(\/|$|\?)/;

self.addEventListener("fetch", (e) => {
  const req = e.request;
  if (req.method !== "GET" || !req.url.startsWith(SCOPE) || NEVER.test(new URL(req.url).pathname)) return;
  if (req.mode === "navigate") {
    // Network first; without internet: exact saved copy, then the same page without its ?query, then the offline page.
    e.respondWith(fetch(req).then((res) => {
      if (res.ok && /\/article\//.test(req.url)) { const copy = res.clone(); caches.open("hh-runtime").then((c) => c.put(req, copy)); }
      return res;
    }).catch(async () => (await caches.match(req)) || (await caches.match(req, { ignoreSearch: true }))
      || (await caches.match(new URL("offline", SCOPE).href))));
    return;
  }
  // Static assets only (never HTML or data): versioned (?v=…), so an exact match is current; offline any copy is used.
  if (!/\.(css|js|svg|png|webp|webmanifest)$/.test(new URL(req.url).pathname)) return;
  e.respondWith(caches.match(req).then((hit) => hit || fetch(req).then((res) => {
    if (res.ok) { const copy = res.clone(); caches.open(VERSION).then((c) => c.put(req, copy)); }
    return res;
  }).catch(() => caches.match(req, { ignoreSearch: true }))));
});
