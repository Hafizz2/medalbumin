@include('errors.layout', [
    'code' => (isset($exception) && method_exists($exception, 'getStatusCode')) ? $exception->getStatusCode() : '500',
    'title' => 'Something went wrong',
    'message' => 'This one is on us, and our team has been told. Please try again in a moment.',
    'icon' => '<path d="M12 3l9 16H3z"/><path d="M12 10v4M12 17v.01"/>',
    'retry' => true,
])
