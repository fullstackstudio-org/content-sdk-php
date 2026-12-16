{{--
    The answer of `GET /_fsc/admin-sso` when the one-click login from the portal does not go through (expired or used link, no access, Hub
    unreachable). Standalone on purpose: no layout and no components (no Hub call), and it says nothing about why a token failed.
    Variables: $status, $title, $message.
--}}
@include('content::errors.standalone', ['status' => $status, 'title' => $title, 'message' => $message, 'home' => false])
