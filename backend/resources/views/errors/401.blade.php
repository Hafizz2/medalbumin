@include('errors.layout', [
    'code' => 401,
    'title' => 'Please log in',
    'message' => 'You need to be signed in to open this page.',
    'icon' => '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    'login' => true,
])
