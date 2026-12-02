@extends('emails.layouts.plain')

@section('title', 'Inventory Notice — ' . $part->name)

@section('content')
<p style="margin: 0 0 16px; font-size: 15px; color: #111827;">
    Hello,
</p>

<p style="margin: 0 0 20px; font-size: 15px; color: #374151;">
    Inventory stock for <strong>{{ $part->name }}</strong> has reached or fallen below its configured reorder threshold and requires replenishment review.
</p>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse: collapse; border-top: 1px solid #E5E7EB; margin: 0 0 22px;">
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB; width: 42%;">Part Code</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $part->code }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Component</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $part->name }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Remaining Stock</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; font-weight: 600; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $part->stock_quantity }} {{ $part->stock_quantity === 1 ? 'unit' : 'units' }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Reorder Level</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $part->reorder_level }} {{ $part->reorder_level === 1 ? 'unit' : 'units' }}</td>
    </tr>
    <tr>
        <td style="padding: 8px 0; font-size: 14px; color: #6B7280; border-bottom: 1px solid #E5E7EB;">Assigned Supplier</td>
        <td style="padding: 8px 0; font-size: 14px; color: #111827; border-bottom: 1px solid #E5E7EB; text-align: right;">{{ $part->supplier?->name ?? 'None assigned' }}</td>
    </tr>
</table>

<p style="margin: 0 0 22px;">
    <a href="{{ route('parts.index') }}" style="display: inline-block; background-color: #111827; color: #FFFFFF; text-decoration: none; font-size: 14px; font-weight: 500; padding: 9px 18px; border-radius: 4px;">
        Open Parts Inventory
    </a>
</p>

<p style="margin: 0; font-size: 14px; color: #374151;">
    Regards,<br>
    <span style="color: #111827; font-weight: 500;">{{ $shopName }}</span>
</p>
@endsection
