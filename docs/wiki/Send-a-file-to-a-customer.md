# Send a file to a customer

A company makes a statement as a PDF for each customer and mails a link to it. The customer opens
the link without an account. After 30 days the link ends, after 90 days the server deletes the file.

A link is better than an attachment when files are large, or when a mail with a wrong address must
be harmless afterwards: you can delete the file and the link opens nothing.

There are three steps: **store** the PDF, **make a link**, **send the mail**. This page shows them

- in [a plain script](#a-plain-script-for-cron) that cron starts,
- in [Laravel](#laravel) with a job in the queue,

and then [what a link protects](#what-a-link-protects) and what it does not.

The access key needs only `s3:PutObject` and `s3:GetObject` for this bucket. **Connect an
application** makes such a key, see [Getting started](Getting-started.md#2-make-a-bucket-and-a-key).

## A plain script for cron

The script expects

- `customers.csv` with a line for each customer: number and address, such as
  `1842,anna@example.com`,
- the finished PDF files, such as `pdf/2026-12/1842.pdf`.

```php
<?php

// php send-statements.php 2026-12

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Noglobe\Client;
use Noglobe\NoglobeException;

const DAY = 86_400; // seconds

$storage = new Client(
    endpoint: 'https://files.example.com',
    accessKey: getenv('NOGLOBE_ACCESS_KEY') ?: '',
    secretKey: getenv('NOGLOBE_SECRET_KEY') ?: '',
);

$month = $argv[1] ?? date('Y-m');
$failed = 0;
is_dir(__DIR__ . '/sent') || mkdir(__DIR__ . '/sent');

$customers = fopen(__DIR__ . '/customers.csv', 'r');
while (($line = fgetcsv($customers, escape: '')) !== false) {
    [$number, $address] = $line;

    // This file says that the customer has the mail already.
    $sent = __DIR__ . "/sent/$month-$number";
    if (is_file($sent)) {
        continue;
    }

    try {
        // 2026/12/customer-1842.pdf
        $key = str_replace('-', '/', $month) . "/customer-$number.pdf";
        $storage->uploadFile('statements', $key, __DIR__ . "/pdf/$month/$number.pdf", expiresIn: 90 * DAY);
        $link = $storage->createLink('statements', $key, 30 * DAY, downloadAs: "Statement $month.pdf");

        $text = "Dear customer,\n\nyour statement for $month is ready. This link works for 30 days:\n\n$link\n";
        if (!mail($address, "Your statement for $month", $text, ['From' => 'billing@example.com'])) {
            throw new RuntimeException('the mail was not accepted');
        }
        touch($sent);
        echo "$number: sent\n";
    } catch (NoglobeException $e) {
        // The server refused. The request id finds the reason in its log.
        $failed++;
        fwrite(STDERR, "$number: $e->errorCode, {$e->getMessage()} (request $e->requestId)\n");
    } catch (RuntimeException $e) {
        // No connection, no PDF, or no mail.
        $failed++;
        fwrite(STDERR, "$number: {$e->getMessage()}\n");
    }
}

exit($failed === 0 ? 0 : 1);
```

One customer with a problem does not stop the others. The script then ends with the status 1, and
you can start it again.

A line for `crontab -e` that runs it at 6:00 on the second day of each month, for the month
before (`%` has to be written as `\%` there, and `date -d` is the one of Linux):

```text
0 6 2 * *  . /etc/statements.env; php /srv/statements/send-statements.php "$(date -d 'last month' +\%Y-\%m)"
```

`/etc/statements.env` contains the two lines with `export` from
[Getting started](Getting-started.md#3-give-the-key-to-the-program). Only the user of this job
should be able to read it.

### Running it twice

A job can be started twice, or stop in the middle. Three things make this harmless:

- **The key of the file follows from the customer and the month.** The second run replaces the same
  file with the same content and does not leave a copy.
- **A new link does not end the old one.** Links are calculated and not stored. If a customer gets
  two, both work.
- **The file in `sent/`** is written after the mail was accepted. Those who have their mail are left
  out. Only if the script is killed exactly between the mail and this line, one customer gets the
  mail twice.

Do not start two of these scripts at the same time: both would see that a mail was not sent yet.

## Laravel

> The parts of this section have been checked for syntax, and the job has been run against a server
> with simple replacements for the classes of Laravel. It has **not** been run inside of a complete
> Laravel application.

They are written for Laravel 11 or newer. Your application has a model `Statement` with the columns
`file_key` and `mailed_at` (a time, empty at first) and a relation `customer`, and a class
`StatementPdf` whose method `make()` returns the bytes of the PDF.

### Settings

```ini
# .env
NOGLOBE_ENDPOINT=https://files.example.com
NOGLOBE_ACCESS_KEY=NK...
NOGLOBE_SECRET_KEY=...
```

In `config/services.php`, inside of the array:

```php
'noglobe' => [
    'endpoint' => env('NOGLOBE_ENDPOINT'),
    'access_key' => env('NOGLOBE_ACCESS_KEY'),
    'secret_key' => env('NOGLOBE_SECRET_KEY'),
],
```

### One object for the application

`app/Providers/AppServiceProvider.php`. Laravel then gives the object to every job and route that
asks for a `Noglobe\Client`:

```php
<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Noglobe\Client;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Client::class, fn () => new Client(
            endpoint: config('services.noglobe.endpoint'),
            accessKey: config('services.noglobe.access_key'),
            secretKey: config('services.noglobe.secret_key'),
        ));
    }
}
```

### The job

`app/Jobs/SendStatement.php`:

```php
<?php

namespace App\Jobs;

use App\Mail\StatementReady;
use App\Models\Statement;
use App\Services\StatementPdf;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Noglobe\Client;
use Noglobe\NoglobeException;

class SendStatement implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    private const DAY = 86_400; // seconds

    public int $tries = 5;

    /** Seconds to wait before each new attempt. */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public Statement $statement)
    {
    }

    /** The same statement is in the queue only once. */
    public function uniqueId(): string
    {
        return (string) $this->statement->id;
    }

    public function handle(Client $storage, StatementPdf $pdf): void
    {
        if ($this->statement->mailed_at !== null) {
            return; // an earlier attempt has finished it
        }

        $key = $this->statement->file_key; // 2026/12/customer-1842.pdf
        try {
            $storage->upload('statements', $key, $pdf->make($this->statement), expiresIn: 90 * self::DAY);
        } catch (NoglobeException $e) {
            if ($e->status >= 500) {
                throw $e; // the server has a problem: the queue tries again later
            }
            $this->fail($e); // a wrong key or bucket does not get better by waiting

            return;
        }

        $link = $storage->createLink('statements', $key, 30 * self::DAY, downloadAs: 'Statement.pdf');
        Mail::to($this->statement->customer->email)->send(new StatementReady($link));
        $this->statement->update(['mailed_at' => now()]);
    }
}
```

If there is no connection, the exception leaves `handle()` and the queue tries again as well. The
file has the same key each time, so an attempt that is repeated replaces it. As in the script, only a
worker that is killed exactly between the mail and the last line sends a mail twice.

Start it with `SendStatement::dispatch($statement);`.

If an employee uploads the PDF in a form instead, store it without reading it into memory:

```php
$file = $request->file('pdf');
$storage->uploadFile('statements', $key, $file->getRealPath(), expiresIn: 90 * 86_400);
```

### The mail

`app/Mail/StatementReady.php`:

```php
<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class StatementReady extends Mailable
{
    public function __construct(public string $link)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your statement is ready');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.statement-ready');
    }
}
```

`resources/views/mail/statement-ready.blade.php`:

```text
<x-mail::message>
Your statement is ready. The button works for 30 days.

<x-mail::button :url="$link">
Open the statement
</x-mail::button>
</x-mail::message>
```

### A short link for customers who sign in

If customers have an account in your application, do not mail the link to the file at all. Mail the
address of this route. It checks who asks, and makes a link that works for five minutes:

```php
<?php

// routes/web.php

use App\Models\Statement;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Noglobe\Client;

Route::get('/statements/{statement}/pdf', function (Statement $statement, Client $storage) {
    Gate::authorize('view', $statement);

    return redirect()->away(
        $storage->createLink('statements', $statement->file_key, 300, downloadAs: 'Statement.pdf'),
    );
})->middleware('auth');
```

The file goes from the storage to the customer directly and not through PHP.

## What a link protects

- **The bucket stays private.** The link opens this one file and nothing else. Changing anything in
  it, such as the number of the customer or the time, makes it invalid.
- **It ends.** After its time it opens a page that says so.
- **Only reading.** Nobody can change or delete the file with it.

What it does not do:

- **It does not know who opens it.** Whoever has the link can open the file, as often as they like,
  also when the mail was forwarded. For very sensitive files use
  [a route with a sign-in](#a-short-link-for-customers-who-sign-in).
- **It does not hide its own text.** The key of the file and the name in `downloadAs` can be read in
  the link. A customer number may be all right there; do not put names or account numbers into them.
- **It does not tell you** whether the customer has opened the file.
- **A single link cannot be ended.** Delete the file instead. [All ways](Links.md#ending-a-link-early).

Do not write links into a log: a link is as good as the file until it ends.
