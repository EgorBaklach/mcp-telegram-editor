<?php

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;

return new class
{
    public function up(): void
    {
        $db = Capsule::connection();

        $db->statement('DROP TYPE IF EXISTS source_status');
        $db->statement('CREATE TYPE source_status AS ENUM (\'pending\', \'published\', \'skipped\')');

        $db->statement('ALTER TABLE openrouter_models ADD COLUMN status source_status NOT NULL DEFAULT \'pending\'');
        $db->statement('UPDATE openrouter_models SET status = CASE WHEN published IS TRUE THEN \'published\'::source_status ELSE \'pending\'::source_status END');
        $db->statement('CREATE INDEX openrouter_models_status_index ON openrouter_models (status)');
        Capsule::schema()->table('openrouter_models', fn(Blueprint $table) => $table->dropColumn('published'));
        $this->timestamps('openrouter_models');

        foreach(['fl_orders', 'hh_vacancies'] as $tableName)
        {
            $db->statement('ALTER TABLE '.$tableName.' ADD COLUMN status source_status NOT NULL DEFAULT \'skipped\'');
            $db->statement('UPDATE '.$tableName.' SET status = CASE WHEN published IS TRUE THEN \'published\'::source_status WHEN published IS NULL AND description IS NOT NULL THEN \'pending\'::source_status ELSE \'skipped\'::source_status END');
            $db->statement('CREATE INDEX '.$tableName.'_status_index ON '.$tableName.' (status)');
            Capsule::schema()->table($tableName, fn(Blueprint $table) => $table->dropColumn('published'));
            $this->timestamps($tableName);
        }
    }

    public function down(): void
    {
        $db = Capsule::connection();

        Capsule::schema()->table('openrouter_models', fn(Blueprint $table) => $table->boolean('published')->default(false));
        $db->statement('UPDATE openrouter_models SET published = (status = \'published\')');
        Capsule::schema()->table('openrouter_models', fn(Blueprint $table) => $table->dropColumn('status'));
        $this->timestamps('openrouter_models');

        foreach(['fl_orders', 'hh_vacancies'] as $tableName)
        {
            Capsule::schema()->table($tableName, fn(Blueprint $table) => $table->boolean('published')->nullable()->index());
            $db->statement('UPDATE '.$tableName.' SET published = CASE status WHEN \'published\' THEN TRUE WHEN \'skipped\' THEN FALSE ELSE NULL END');
            Capsule::schema()->table($tableName, fn(Blueprint $table) => $table->dropColumn('status'));
            $this->timestamps($tableName);
        }

        $db->statement('DROP TYPE IF EXISTS source_status');
    }

    private function timestamps(string $tableName): void
    {
        $db = Capsule::connection();

        $db->statement('ALTER TABLE '.$tableName.' RENAME COLUMN created_at TO _created_at');
        $db->statement('ALTER TABLE '.$tableName.' RENAME COLUMN updated_at TO _updated_at');

        Capsule::schema()->table($tableName, fn(Blueprint $table) => $table->timestamps());

        $db->statement('UPDATE '.$tableName.' SET created_at = _created_at, updated_at = _updated_at');

        Capsule::schema()->table($tableName, fn(Blueprint $table) => $table->dropColumn(['_created_at', '_updated_at']));
    }
};
