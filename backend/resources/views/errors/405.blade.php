@include('errors.layout', [
    'code' => 405,
    'title' => 'That didn’t work',
    'message' => 'This page can’t be opened that way. Go back and try again from the page you were on.',
    'icon' => '<path d="M4 12h16M14 6l6 6-6 6"/>',
])
