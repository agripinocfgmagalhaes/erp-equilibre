self.addEventListener('install', () => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

// Mantem tudo sempre online (seguro para CSRF/Livewire/Filament)
self.addEventListener('fetch', () => {});
