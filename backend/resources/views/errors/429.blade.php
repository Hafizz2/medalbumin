@include('errors.layout', [
    'code' => 429,
    'title' => 'Too many tries',
    'message' => 'Please wait a minute, then try again.',
    'icon' => '<path d="M6 3h12M6 21h12M7 3c0 5 10 5 10 9s-10 4-10 9M17 3c0 5-10 5-10 9"/>',
    'retry' => true,
])
