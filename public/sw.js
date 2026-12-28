// Mom & Kids Apparel — makes the site installable as an app. Nothing is
// cached: every page and every figure comes from the server. When the
// network is down, a page load shows a short "you're offline" note.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

const OFFLINE = `<!doctype html><html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1"><title>Offline</title>
<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font-family:system-ui,sans-serif;background:#081c4e;color:#fff;text-align:center;padding:24px}
button{margin-top:16px;border:0;border-radius:8px;padding:10px 18px;font-weight:600;background:#22d3ee;color:#081c4e}</style></head>
<body><div><h1 style="font-size:20px">No internet connection</h1>
<p style="opacity:.8">Mom &amp; Kids Apparel needs the internet. Check the connection and try again.</p>
<button onclick="location.reload()">Try again</button></div></body></html>`;

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }
    event.respondWith(
        fetch(event.request).catch(() => new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }))
    );
});
