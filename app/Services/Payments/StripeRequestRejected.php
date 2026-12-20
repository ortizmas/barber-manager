<?php

namespace App\Services\Payments;

use Illuminate\Validation\ValidationException;

/** Stripe answered with an error that guarantees nothing was created on its side. */
class StripeRequestRejected extends ValidationException {}
