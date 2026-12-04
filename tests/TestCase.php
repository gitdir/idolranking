<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /** SQLite catalog and ownership tables used when a test creates a member. */
    protected function createMemberFanGardenTables(): void
    {
        DB::statement('CREATE TABLE fan_garden_items (
            idx INTEGER PRIMARY KEY AUTOINCREMENT, item_code TEXT NOT NULL UNIQUE,
            flower_species_code TEXT, flower_color_code TEXT, appearance_weight INTEGER NOT NULL DEFAULT 100,
            product_name TEXT, category_code TEXT NOT NULL, item_type TEXT NOT NULL,
            image_path TEXT NOT NULL, display_width INTEGER NOT NULL, display_height INTEGER NOT NULL,
            is_rotatable INTEGER NOT NULL DEFAULT 0, is_flippable INTEGER NOT NULL DEFAULT 1,
            is_removable INTEGER NOT NULL DEFAULT 1, is_deletable INTEGER NOT NULL DEFAULT 1,
            heart_price INTEGER NOT NULL DEFAULT 0, sales_limit INTEGER NOT NULL DEFAULT 0,
            duration_days INTEGER, is_on_sale INTEGER NOT NULL DEFAULT 0, is_active INTEGER NOT NULL DEFAULT 1,
            welcome_enabled INTEGER NOT NULL DEFAULT 0, welcome_auto_place INTEGER NOT NULL DEFAULT 0,
            is_admin_only INTEGER NOT NULL DEFAULT 0, sort_order INTEGER NOT NULL DEFAULT 0,
            created_at TEXT, updated_at TEXT, deleted_at TEXT
        )');
        DB::statement('CREATE TABLE fan_garden_inventory (
            idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER NOT NULL, item_idx INTEGER NOT NULL,
            acquisition_type TEXT NOT NULL, duration_days INTEGER, acquired_at TEXT NOT NULL,
            activated_at TEXT, expires_at TEXT, expired_at TEXT, deleted_at TEXT
        )');
        DB::statement('CREATE TABLE fan_gardens (
            idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER NOT NULL UNIQUE,
            title TEXT, background_inventory_idx INTEGER, revision INTEGER NOT NULL DEFAULT 0,
            created_at TEXT, updated_at TEXT
        )');
        DB::statement('CREATE TABLE fan_garden_placements (
            idx INTEGER PRIMARY KEY AUTOINCREMENT, garden_idx INTEGER NOT NULL,
            inventory_idx INTEGER UNIQUE, flower_idx INTEGER UNIQUE,
            position_x REAL NOT NULL, position_y REAL NOT NULL, flip_x INTEGER NOT NULL DEFAULT 0,
            rotation_angle INTEGER NOT NULL DEFAULT 0, z_index INTEGER NOT NULL,
            created_at TEXT, updated_at TEXT
        )');
        DB::statement('CREATE TABLE fan_garden_item_transactions (
            idx INTEGER PRIMARY KEY AUTOINCREMENT, member_idx INTEGER NOT NULL, actor_member_idx INTEGER,
            item_idx INTEGER NOT NULL, inventory_idx INTEGER, transaction_type TEXT NOT NULL,
            acquisition_reason TEXT, heart_amount INTEGER NOT NULL DEFAULT 0, heart_history_idx INTEGER,
            operation_key TEXT NOT NULL UNIQUE, created_at TEXT
        )');
        DB::statement('CREATE TABLE fan_garden_item_refunds (
            idx INTEGER PRIMARY KEY AUTOINCREMENT, purchase_transaction_idx INTEGER NOT NULL UNIQUE,
            inventory_idx INTEGER NOT NULL UNIQUE, member_idx INTEGER NOT NULL,
            administrator_idx INTEGER NOT NULL, heart_amount INTEGER NOT NULL,
            heart_history_idx INTEGER UNIQUE, reason TEXT NOT NULL, created_at TEXT
        )');
    }
}
