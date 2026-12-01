<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('emails:dispatch-scheduled')->everyMinute()->withoutOverlapping();
