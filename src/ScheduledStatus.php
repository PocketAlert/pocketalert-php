<?php

declare(strict_types=1);

namespace PocketAlert;

enum ScheduledStatus: string
{
    case Pending = 'pending';
    case Sending = 'sending';
    case Sent = 'sent';
    case Canceled = 'canceled';
    case Failed = 'failed';
}
