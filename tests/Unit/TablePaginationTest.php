<?php

namespace Tests\Unit;

use App\Support\TablePagination;
use Illuminate\Http\Request;
use Tests\TestCase;

class TablePaginationTest extends TestCase
{
    public function test_it_accepts_supported_page_sizes_and_all(): void
    {
        $this->assertSame(10, TablePagination::resolve(Request::create('/', 'GET', ['per_page' => '10'])));
        $this->assertSame(20, TablePagination::resolve(Request::create('/', 'GET', ['per_page' => '20'])));
        $this->assertSame(50, TablePagination::resolve(Request::create('/', 'GET', ['per_page' => '50'])));
        $this->assertSame(TablePagination::ALL, TablePagination::resolve(Request::create('/', 'GET', ['per_page' => 'all'])));
        $this->assertSame(TablePagination::ALL, TablePagination::resolve(Request::create('/', 'GET', ['per_page' => ' ALL '])));
    }

    public function test_it_falls_back_to_the_default_for_missing_or_invalid_values(): void
    {
        $this->assertSame(20, TablePagination::resolve(Request::create('/', 'GET')));
        $this->assertSame(20, TablePagination::resolve(Request::create('/', 'GET', ['per_page' => '25'])));
        $this->assertSame(20, TablePagination::resolve(Request::create('/', 'GET', ['per_page' => '0'])));
        $this->assertSame(10, TablePagination::resolve(Request::create('/', 'GET', ['per_page' => 'nope']), 10));
        $this->assertSame(20, TablePagination::resolve(Request::create('/', 'GET'), 999));
    }
}
