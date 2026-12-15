@include('jordan.live.record-summary', [
    'title' => $recordTitle ?? $bookingRecord->service_name ?? $bookingRecord->booking_number,
    'status' => $recordStatus ?? str($bookingRecord->status)->headline(),
    'facts' => [
        $recordDateLabel ?? 'Scheduled for' => ($recordDate ?? $bookingRecord->start_at)?->format('d M Y, H:i'),
        'Total' => 'JOD '.number_format((float) $bookingRecord->total_price, 3),
    ],
    'url' => $recordUrl ?? route('checkout', $bookingRecord),
    'action' => $recordAction ?? 'View booking',
])
