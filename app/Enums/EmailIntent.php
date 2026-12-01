<?php

namespace App\Enums;

/**
 * What the user wants to do when submitting the compose form.
 */
enum EmailIntent: string
{
    case Draft = 'draft';
    case Schedule = 'schedule';
    case Send = 'send';
}
