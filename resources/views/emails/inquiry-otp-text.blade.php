Verification Code — {!! $inquiry->reference_number !!}

Dear {!! $inquiry->customer_name !!},

Use this 6-digit verification code to access your inquiry conversation ({!! $inquiry->reference_number !!}):

{!! $otpCode !!}

This code expires in 15 minutes. If you did not request this, you can safely ignore this email.

@include('emails.partials.text-footer')
