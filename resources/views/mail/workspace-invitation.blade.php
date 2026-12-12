<!DOCTYPE html>
<html lang="en">
    <body style="font-family: sans-serif; color: #292524; line-height: 1.5; padding: 24px;">
        <h2 style="color: #3B2874; margin-bottom: 12px;">
            Join {{ $workspaceName }} on Trellis
        </h2>
        <p>
            {{ $inviterName }} invited you to collaborate in the
            <strong>{{ $workspaceName }}</strong> workspace as a
            <strong>{{ $role }}</strong>.
        </p>
        <p style="margin: 24px 0;">
            <a
                href="{{ $registerUrl }}"
                style="display: inline-block; background: #D8CCF8; color: #3B2874; text-decoration: none; font-weight: 600; padding: 10px 18px; border-radius: 10px;"
            >
                Accept invitation &amp; create account
            </a>
        </p>
        <p style="font-size: 13px; color: #78716C;">
            Register with this email address and you will automatically be added to {{ $workspaceName }}.
        </p>
    </body>
</html>
