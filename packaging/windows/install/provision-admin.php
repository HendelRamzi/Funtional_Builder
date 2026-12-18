<?php

use App\Models\User;
use App\Modules\AccessControl\Domain\ApplicationRole;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

require dirname(__DIR__).'/application/vendor/autoload.php';

$app = require dirname(__DIR__).'/application/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// This program is invoked by the elevated installer, outside Apache's document root.
if (User::query()->exists()) {
    exit(0);
}

try {
    $input = stream_get_contents(STDIN);
    if (str_starts_with($input, "\xEF\xBB\xBF")) {
        $input = substr($input, 3);
    }

    $data = Validator::make(json_decode($input, true, flags: JSON_THROW_ON_ERROR), [
        'email' => ['required', 'email', 'max:255'],
        'password' => ['required', 'string', 'min:12', 'max:72'],
    ])->validate();

    DB::transaction(function () use ($data): void {
        app(RolesAndPermissionsSeeder::class)->run();
        $user = User::create(['name' => 'Administrator', 'email' => $data['email'], 'password' => $data['password']]);
        $user->assignRole(ApplicationRole::SuperAdmin->value);
    });
} catch (Throwable $exception) {
    // The local diagnostic log must never contain the administrator's password.
    error_log(sprintf('Administrator setup ERROR: %s (%s)', get_class($exception), $exception->getCode()));
    fwrite(STDERR, "Administrator setup failed. Use a valid email address and a password of 12 to 72 characters.\n");
    exit(1);
}
