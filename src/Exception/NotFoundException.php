<?php

declare(strict_types=1);

namespace PocketAlert\Exception;

/**
 * HTTP 404. Also raised for HTTP 500 with the body {"error": "record not found"},
 * which is how the API currently reports most missing resources.
 */
final class NotFoundException extends ApiException {}
