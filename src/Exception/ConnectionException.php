<?php

declare(strict_types=1);

namespace PocketAlert\Exception;

/**
 * The request never produced an HTTP response (DNS, TCP, TLS or read failure).
 */
class ConnectionException extends PocketAlertException {}
