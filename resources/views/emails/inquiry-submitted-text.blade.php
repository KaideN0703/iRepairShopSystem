Inquiry Received — {!! $inquiry->reference_number !!}

Dear {!! $inquiry->customer_name !!},

Thank you for reaching out. We have received your repair inquiry for your {!! $inquiry->deviceFullName() !!} ({!! $inquiry->issue_category !!}).

Inquiry Reference Number: {!! $inquiry->reference_number !!}
Status: {!! $inquiry->status !!}

Our staff will review your inquiry and respond as soon as possible. Open your private conversation using this secure link:
{!! $conversationUrl !!}

@include('emails.partials.text-footer')
