@include('errors.layout', [
    'code' => 404,
    'title' => 'Page not found',
    'message' => 'This page doesn’t exist or has moved. Check the address, or head back and keep studying.',
    'icon' => '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.2-4.2M9 9l4 4M13 9l-4 4"/>',
])
