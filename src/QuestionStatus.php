<?php

declare(strict_types=1);

namespace PocketAlert;

enum QuestionStatus: string
{
    case Pending = 'pending';
    case Answered = 'answered';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
}
