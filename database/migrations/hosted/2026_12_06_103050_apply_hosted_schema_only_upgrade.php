<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $connection = DB::connection($this->getConnection());

        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('The hosted schema update requires the MySQL connection.');
        }

        $sql = File::get(__DIR__.'/irepairlink-schema-update.sql');

        // Execute each statement on the same session as its PREPARE and EXECUTE.
        foreach (explode(";\n", str_replace("\r\n", "\n", $sql)) as $statement) {
            if (trim($statement) !== '') {
                $connection->unprepared($statement);
            }
        }
    }

    public function down(): void
    {
        throw new LogicException('This additive upgrade is forward-only. A rollback could remove live repair records.');
    }
};
