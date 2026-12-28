<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->after('name');
        });

        $used = [];
        $users = DB::table('users')->orderBy('id')->get(['id', 'name', 'email', 'role']);

        foreach ($users as $user) {
            $base = $user->role === 'admin' && ! in_array('admin', $used, true)
                ? 'admin'
                : Str::of((string) $user->email)
                    ->before('@')
                    ->lower()
                    ->replaceMatches('/[^a-z0-9_-]+/', '_')
                    ->trim('_')
                    ->limit(40, '')
                    ->toString();

            if ($base === '' || strlen($base) < 3) {
                $base = 'user_'.$user->id;
            }

            $candidate = $base;
            $suffix = 2;
            while (in_array($candidate, $used, true)) {
                $candidate = Str::limit($base, 44, '').'_'.$suffix;
                $suffix++;
            }

            $used[] = $candidate;

            DB::table('users')
                ->where('id', $user->id)
                ->update(['username' => $candidate]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
