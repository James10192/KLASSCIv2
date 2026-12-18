<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection();
        if ($db->getDriverName() !== 'mysql') {
            return;
        }

        $column = $db->selectOne("SHOW FULL COLUMNS FROM esbtp_attendances WHERE Field = 'statut'");
        if (! $column || ! str_starts_with($column->Type, 'enum(') || str_contains($column->Type, "'late'")) {
            return;
        }

        // Conserver l'ordre des indices ENUM et les anciennes valeurs, dont « retard ».
        if (! preg_match("/^enum\\('[a-zA-Z0-9_-]+'(?:,'[a-zA-Z0-9_-]+')*\\)$/D", $column->Type)
            || ! preg_match('/^[a-zA-Z0-9_]+$/D', $column->Collation)) {
            throw new UnexpectedValueException('Définition inattendue de esbtp_attendances.statut');
        }

        $type = substr($column->Type, 0, -1).",'late')";
        $nullable = $column->Null === 'YES' ? 'NULL' : 'NOT NULL';
        $default = $column->Default === null ? '' : ' DEFAULT '.$db->getPdo()->quote($column->Default);
        $comment = $db->getPdo()->quote($column->Comment);
        $db->statement("ALTER TABLE esbtp_attendances MODIFY statut $type COLLATE {$column->Collation} $nullable$default COMMENT $comment");
    }

    public function down(): void
    {
        // Retirer « late » tronquerait les retards enregistrés après la migration.
    }
};
