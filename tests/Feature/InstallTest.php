<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Core\Schema;
use App\Services\DemoData;
use Tests\AppTestCase;

final class InstallTest extends AppTestCase
{
    public function testSchemaHasFourteenTables(): void
    {
        self::assertCount(14, Schema::tables($this->db));
    }

    public function testDemoDataFillsEveryRole(): void
    {
        (new DemoData($this->db, $this->app()->placements))->load(self::PASSWORD);
        foreach (['coordinator', 'student', 'supervisor', 'lecturer'] as $name) {
            $this->session = [];
            $this->assertRedirect('/dashboard', $this->post('/login', ['email' => "{$name}@example.com", 'password' => self::PASSWORD]));
            self::assertSame(200, $this->get('/dashboard')->status);
        }
    }
}
