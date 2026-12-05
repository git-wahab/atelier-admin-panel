<x-mail.layout :title="'Contact form: '.$contact->topic">
    <p style="margin:0 0 16px;font-size:15px;">
        <strong>{{ $contact->name }}</strong> wrote in about {{ $contact->topic }}.
    </p>

    @if ($contact->order_reference)
        <p style="margin:0 0 16px;font-size:14px;color:#6b6b6b;">
            About order {{ $contact->order_reference }}.
        </p>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"
           style="border-collapse:collapse;margin:0 0 20px;background:#f6f6f4;border-radius:6px;">
        <tr>
            <td style="padding:16px;font-size:14px;white-space:pre-line;">{{ $contact->message }}</td>
        </tr>
    </table>

    {{-- Reply-To is already set to the sender, so hitting reply in any client
         reaches them. The link is for the person who wants a fresh message
         with the quoting already done. --}}
    <p style="margin:0 0 16px;">
        <a href="{{ $contact->replyLink() }}"
           style="display:inline-block;padding:10px 16px;background:#141414;color:#ffffff;
                  border-radius:6px;font-size:14px;text-decoration:none;">
            Reply to {{ $contact->name }}
        </a>
    </p>

    <p style="margin:0;color:#6b6b6b;font-size:13px;">
        {{ $contact->email }} · <a href="{{ route('admin.messages.show', $contact) }}" style="color:#6b6b6b;">Open in the panel</a>
    </p>
</x-mail.layout>
