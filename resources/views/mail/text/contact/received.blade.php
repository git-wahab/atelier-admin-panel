{{ $contact->name }} wrote in about {{ $contact->topic }}.
@if ($contact->order_reference)
About order {{ $contact->order_reference }}.
@endif

{{ $contact->message }}

Reply to: {{ $contact->email }}
Open in the panel: {{ route('admin.messages.show', $contact) }}
