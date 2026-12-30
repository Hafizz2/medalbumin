@include('errors.layout', [
    'code' => (isset($exception) && method_exists($exception, 'getStatusCode')) ? $exception->getStatusCode() : '400',
    'title' => 'That didn’t work',
    'message' => 'We couldn’t open this page. Go back and try again.',
])
