<x-layouts.webapp title="Offline" :bare="true">
    <div class="min-h-screen flex flex-col items-center justify-center gap-3 p-6 text-center">
        <x-brand size="lg" />
        <h1 class="font-display text-xl font-semibold">You're offline</h1>
        <p class="text-sm text-muted max-w-sm">Connect to the internet to keep studying. To study without internet, download departments in the MedAlbumin phone app.</p>
        <a href="/app" class="btn btn-primary no-underline">Try again</a>
    </div>
</x-layouts.webapp>
