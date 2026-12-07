<?php

namespace Tests\Feature;

use App\Models\ErrorLog;
use PHPUnit\Framework\TestCase;

class ErrorLogDiagnosisTest extends TestCase
{
    private function dx(string $exception, string $message): array
    {
        return (new ErrorLog(['exception' => $exception, 'message' => $message]))->diagnosis();
    }

    public function test_known_errors_are_explained_and_prioritised(): void
    {
        $this->assertSame('fix', $this->dx('Illuminate\Database\QueryException', "SQLSTATE[42S02]: Base table or view not found: 1146 Table 'x.documents' doesn't exist")['priority']);
        $this->assertSame('Database not updated', $this->dx('Illuminate\Database\QueryException', 'SQLSTATE[42S22]: Column not found: Unknown column')['kind']);
        $this->assertSame('noise', $this->dx('PDOException', 'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found')['priority']);
        $this->assertSame('fix', $this->dx('Error', 'Call to undefined method App\Foo::bar()')['priority']);
        $this->assertSame('watch', $this->dx('RuntimeException', 'something nobody has seen')['priority']);
    }
}
