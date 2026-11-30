<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Tambah reserved_stock pada tabel items untuk mekanisme soft-lock stok
        if (!Schema::hasColumn('items', 'reserved_stock')) {
            Schema::table('items', function (Blueprint $table) {
                $table->integer('reserved_stock')->default(0)->after('stock');
            });
        }

        // 2. Upgrade tabel item_requests menjadi header yang mendukung workflow profesional
        Schema::table('item_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('item_requests', 'request_code')) {
                $table->string('request_code', 30)->nullable()->unique()->after('id');
            }
            if (!Schema::hasColumn('item_requests', 'priority')) {
                $table->string('priority', 20)->default('normal')->after('type');
            }
            if (!Schema::hasColumn('item_requests', 'department')) {
                $table->string('department', 100)->nullable()->after('priority');
            }
            if (!Schema::hasColumn('item_requests', 'needed_by')) {
                $table->date('needed_by')->nullable()->after('department');
            }
            if (!Schema::hasColumn('item_requests', 'approval_note')) {
                $table->text('approval_note')->nullable()->after('rejection_reason');
            }
            if (!Schema::hasColumn('item_requests', 'prepared_by')) {
                $table->foreignId('prepared_by')->nullable()->after('processed_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('item_requests', 'prepared_at')) {
                $table->timestamp('prepared_at')->nullable()->after('prepared_by');
            }
            if (!Schema::hasColumn('item_requests', 'received_by')) {
                $table->foreignId('received_by')->nullable()->after('prepared_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('item_requests', 'received_at')) {
                $table->timestamp('received_at')->nullable()->after('received_by');
            }
            if (!Schema::hasColumn('item_requests', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('received_at');
            }
        });

        // Ubah item_id & quantity jadi nullable dan status jadi string(30)
        // Gunakan raw SQL untuk MySQL agar aman tanpa doctrine/dbal issues, dan fallback untuk SQLite
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement("ALTER TABLE item_requests MODIFY item_id BIGINT UNSIGNED NULL");
            DB::statement("ALTER TABLE item_requests MODIFY quantity INT NULL");
            DB::statement("ALTER TABLE item_requests MODIFY status VARCHAR(30) NOT NULL DEFAULT 'pending'");
        } else {
            Schema::table('item_requests', function (Blueprint $table) {
                $table->unsignedBigInteger('item_id')->nullable()->change();
                $table->integer('quantity')->nullable()->change();
                $table->string('status', 30)->default('pending')->change();
            });
        }

        // 3. Buat tabel detail item_request_items (multi-item dalam 1 request)
        if (!Schema::hasTable('item_request_items')) {
            Schema::create('item_request_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('item_request_id')->constrained('item_requests')->cascadeOnDelete();
                $table->foreignId('item_id')->constrained('items');
                $table->integer('requested_qty');
                $table->integer('approved_qty')->nullable();
                $table->integer('fulfilled_qty')->nullable();
                $table->string('batch_number', 100)->nullable();
                $table->date('expired_at')->nullable();
                $table->string('notes')->nullable();
                $table->timestamps();
            });
        }

        // 4. Buat tabel audit trail item_request_logs
        if (!Schema::hasTable('item_request_logs')) {
            Schema::create('item_request_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('item_request_id')->constrained('item_requests')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 50);
                $table->string('from_status', 30)->nullable();
                $table->string('to_status', 30);
                $table->text('note')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        // 5. Backfill data lama agar request yang sudah ada punya request_code & detail item
        $existingRequests = DB::table('item_requests')->whereNull('request_code')->get();
        foreach ($existingRequests as $req) {
            $prefix = 'REQ-' . date('Ym', strtotime($req->created_at ?? 'now'));
            $code = $prefix . '-' . str_pad($req->id, 4, '0', STR_PAD_LEFT);
            DB::table('item_requests')->where('id', $req->id)->update(['request_code' => $code]);

            if ($req->item_id && $req->quantity) {
                $hasDetail = DB::table('item_request_items')->where('item_request_id', $req->id)->exists();
                if (!$hasDetail) {
                    DB::table('item_request_items')->insert([
                        'item_request_id' => $req->id,
                        'item_id' => $req->item_id,
                        'requested_qty' => $req->quantity,
                        'approved_qty' => $req->status === 'approved' ? $req->quantity : null,
                        'fulfilled_qty' => $req->status === 'approved' ? $req->quantity : null,
                        'created_at' => $req->created_at ?? now(),
                        'updated_at' => $req->updated_at ?? now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('item_request_logs');
        Schema::dropIfExists('item_request_items');

        Schema::table('item_requests', function (Blueprint $table) {
            $cols = [
                'request_code', 'priority', 'department', 'needed_by',
                'approval_note', 'prepared_by', 'prepared_at',
                'received_by', 'received_at', 'cancelled_at',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('item_requests', $col)) {
                    if (in_array($col, ['prepared_by', 'received_by'])) {
                        $table->dropConstrainedForeignId($col);
                    } else {
                        $table->dropColumn($col);
                    }
                }
            }
        });

        if (Schema::hasColumn('items', 'reserved_stock')) {
            Schema::table('items', function (Blueprint $table) {
                $table->dropColumn('reserved_stock');
            });
        }
    }
};
