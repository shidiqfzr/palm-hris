<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Domain rule violation for monthly Bezetting period governance; safe to display to admin users.
 */
class BezettingPeriodRuleViolationException extends RuntimeException {}
