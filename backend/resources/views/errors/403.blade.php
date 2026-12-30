@include('errors.layout', [
    'code' => 403,
    'title' => 'You can’t open this page',
    'message' => 'Your account doesn’t have access to this page. If you think it should, log in with the right account or contact us.',
    'icon' => '<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>',
    'login' => true,
])
