<?php

namespace App\Support;

use RuntimeException;

/**
 * A comment was refused because the support ticket is completed (ADR-31). Callers turn it into a validation
 * error.
 */
class TicketCompleted extends RuntimeException {}
