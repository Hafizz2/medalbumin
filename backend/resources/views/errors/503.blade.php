@include('errors.layout', [
    'code' => 503,
    'title' => 'Back in a minute',
    'message' => 'We’re updating MedAlbumin right now. This page refreshes on its own.',
    'icon' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/>',
    'retry' => true,
    'refresh' => 30,
])
