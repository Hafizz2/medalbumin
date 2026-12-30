@include('errors.layout', [
    'code' => 419,
    'title' => 'This page expired',
    'message' => 'For your security the page timed out. Refresh it and try again.',
    'icon' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'retry' => true,
])
