<?php

namespace App\Exceptions;

use RuntimeException;

/** Midtrans reports a different amount than the one billed. */
class PaymentAmountMismatchException extends RuntimeException {}
