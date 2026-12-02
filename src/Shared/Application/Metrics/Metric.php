<?php

declare(strict_types=1);

namespace App\Shared\Application\Metrics;

/**
 * Every metric the application emits, in one place (definitions: PrometheusMetrics::DEFINITIONS).
 * Exposed with the "dispatch_" prefix, e.g. dispatch_deliveries_total.
 */
final class Metric
{
    /** counter {category} */
    public const string NOTIFICATIONS_ACCEPTED = 'notifications_accepted_total';
    /** counter {decision}: dispatched | deferred | suppressed */
    public const string FANOUT_DECISIONS = 'fanout_decisions_total';
    /** histogram {category}: seconds from "may go out" (created / sendAt / quiet-hours end) to fan-out */
    public const string DISPATCH_LAG = 'dispatch_lag_seconds';
    /** counter {channel, outcome}: sent | retry | failed_permanent | failed_transient | skipped */
    public const string DELIVERIES = 'deliveries_total';
    /** histogram {channel}: wall time of one provider batch (concurrent requests) */
    public const string PROVIDER_BATCH_SECONDS = 'provider_batch_seconds';
    /** histogram: messages per delivery batch */
    public const string DELIVERY_BATCH_SIZE = 'delivery_batch_size';
    /** counter */
    public const string DEVICES_EXPIRED = 'devices_expired_total';
    /** counter {kind}: lost_attempt | overdue_retry | failed */
    public const string DELIVERIES_RECOVERED = 'deliveries_recovered_total';
    /** counter {route, method, status} */
    public const string HTTP_REQUESTS = 'http_requests_total';
    /** histogram {route} */
    public const string HTTP_REQUEST_SECONDS = 'http_request_seconds';
}
