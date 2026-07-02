<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('subscriptions:check-expired')->daily()->at('00:30');
Schedule::command('subscriptions:notify-expiring')->daily()->at('08:00');
