<?php

namespace Tests\Feature;

use App\Models\Reader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReaderPauseTest extends TestCase
{
    use RefreshDatabase;

    public function test_pause_flag_defaults_to_false_and_can_be_set_true(): void
    {
        $reader = Reader::create([
            'name' => 'Jane Doe',
            'phone_number' => '+251911111111',
            'chat_id' => 900000001,
        ])->fresh();

        $this->assertSame(false, $reader->paused);

        $reader->fill(['paused' => true])->save();

        $this->assertSame(true, $reader->fresh()->paused);
    }
}
