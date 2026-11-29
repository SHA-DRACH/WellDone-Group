<?php

use App\Models\EmployeeDocument;
use App\Models\EmployeeTraining;
use App\Models\User;
use App\Notifications\ExpiryDigest;
use App\Services\Assistant\KnowledgeBase;
use App\Services\OtpService;
use App\Support\Roles;
use Illuminate\Support\Facades\Notification;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
 * Housekeeping: drop one-time codes older than a week. They are already
 * expired and spent by then; keeping them serves no purpose and the table
 * would grow without bound.
 */
Schedule::call(fn () => app(OtpService::class)->prune())
    ->daily()
    ->name('prune-otp-codes')
    ->withoutOverlapping();

/*
 * Every weekday morning, HR is told what is lapsing: certificates and
 * documents that expired in the last week or expire within 30 days. Sent to
 * the HR Director and HR Managers; nothing is sent on a day with nothing to
 * report.
 */
Artisan::command('hr:expiry-reminders', function () {
    $from = today()->subDays(7)->toDateString();
    $to = today()->addDays(30)->toDateString();

    $items = EmployeeTraining::query()
        ->whereBetween('certificate_expiry', [$from, $to])
        ->whereHas('employee', fn ($q) => $q->employed())
        ->with('employee:id,first_name,middle_name,last_name')
        ->get()
        ->map(fn (EmployeeTraining $t) => ['date' => $t->certificate_expiry, 'employee' => $t->employee->full_name, 'what' => $t->title.' certificate', 'label' => $t->expiry_label])
        ->concat(EmployeeDocument::query()
            ->whereBetween('expiry_date', [$from, $to])
            ->whereHas('employee', fn ($q) => $q->employed())
            ->with('employee:id,first_name,middle_name,last_name')
            ->get()
            ->map(fn (EmployeeDocument $d) => ['date' => $d->expiry_date, 'employee' => $d->employee->full_name, 'what' => $d->type_label, 'label' => $d->expiry_label]))
        ->sortBy('date')
        ->values();

    if ($items->isEmpty()) {
        $this->info('Nothing expiring.');

        return;
    }

    $recipients = User::query()
        ->role([Roles::HR_DIRECTOR, Roles::HR_MANAGER])
        ->where('is_active', true)
        ->get();

    Notification::send($recipients, new ExpiryDigest($items));

    $this->info("Sent {$items->count()} items to {$recipients->count()} people.");
})->purpose('Email HR the certificates and documents that are expiring');

Schedule::command('hr:expiry-reminders')
    ->weekdays()
    ->at('07:30')
    ->name('hr-expiry-reminders')
    ->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * The assistant's knowledge base expires on its own timer, so new content
 * appears within the cache window without anyone doing anything. This is for
 * when that wait is not acceptable — a vacancy published minutes before it is
 * announced, a correction to a service description.
 */
Artisan::command('assistant:refresh', function (KnowledgeBase $knowledge) {
    $knowledge->flush();

    $this->info('Rebuilt the site assistant knowledge base: '.count($knowledge->all()).' entries.');
})->purpose('Rebuild the site assistant knowledge base from current site content');

/*
 * Re-send the "your account is ready — choose your password" email.
 *
 *   php artisan staff:invite                     everyone who has not yet set a password
 *   php artisan staff:invite someone@example.com  just these people
 *
 * Use it after correcting a leader's email address, or when a link expired
 * before they used it. Queued like every other email: a queue worker must be
 * running for it to send.
 */
Artisan::command('staff:invite {email?* : Addresses to invite; omit for everyone still on a first password}', function () {
    $emails = $this->argument('email');

    $users = User::query()
        ->where('is_active', true)
        ->whereDoesntHave('roles', fn ($q) => $q->where('name', Roles::CLIENT))
        ->when($emails, fn ($q) => $q->whereIn('email', $emails), fn ($q) => $q->where('must_change_password', true))
        ->with('division')
        ->get();

    if ($users->isEmpty()) {
        $this->warn('No matching staff accounts.');

        return;
    }

    foreach ($users as $user) {
        $user->notify(new App\Notifications\StaffAccountCreated($user));
        $this->line('  Queued invitation for '.$user->name.' <'.$user->email.'>');
    }

    $this->info($users->count().' invitation(s) queued.');
})->purpose('Email staff a link to choose their password');

/*
 * Last resort for a locked-out Super Administrator: clears their two-step
 * sign-in so they can set it up again. Needs access to the server.
 *
 *   php artisan two-step:reset someone@example.com
 */
Artisan::command('two-step:reset {email}', function (string $email) {
    $user = User::query()->where('email', $email)->firstOrFail();
    $user->clearTwoFactor();
    activity('security')->performedOn($user)->event('two-factor-reset')->log('Reset two-step sign-in from the server');
    $this->info('Two-step sign-in reset for '.$user->name.'.');
})->purpose('Reset two-step sign-in for an account');

/*
 * Give every document uploaded before the register existed its Doc ID. Safe
 * to run again: a document already registered is left alone.
 */
Artisan::command('documents:register', function () {
    $count = 0;

    foreach ([
        App\Models\DocumentReview::class, App\Models\StaffMessage::class, App\Models\EmployeeDocument::class,
        App\Models\EmployeeTraining::class, App\Models\Expense::class, App\Models\Download::class,
        App\Models\Certificate::class, App\Models\JobApplication::class, App\Models\JobApplicationDocument::class,
        App\Models\QuoteRequestFile::class, App\Models\Division::class,
    ] as $model) {
        $model::query()->whereDoesntHave('registeredDocument')->chunkById(100, function ($rows) use (&$count) {
            foreach ($rows as $row) {
                $entry = $row->registerDocument();
                $count += $entry ? 1 : 0;

                if ($entry && $row instanceof App\Models\DocumentReview && $row->status === 'approved') {
                    $entry->markVerified($row->reviewer()->first());
                }
            }
        });
    }

    $this->info($count.' document(s) given a Document ID.');
})->purpose('Give existing documents a Document ID');
