Inventory Notice — {!! $part->name !!}

Hello,

Inventory stock for {!! $part->name !!} has reached or fallen below its configured reorder threshold and requires replenishment review.

Part Code: {!! $part->code !!}
Component: {!! $part->name !!}
Remaining Stock: {!! $part->stock_quantity !!} {!! $part->stock_quantity === 1 ? 'unit' : 'units' !!}
Reorder Level: {!! $part->reorder_level !!} {!! $part->reorder_level === 1 ? 'unit' : 'units' !!}
Assigned Supplier: {!! $part->supplier?->name ?? 'None assigned' !!}

Open Parts Inventory:
{!! route('parts.index') !!}

@include('emails.partials.text-footer')
