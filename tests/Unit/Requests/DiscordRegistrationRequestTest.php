<?php

namespace Tests\Unit\Requests;

use App\Http\Requests\Auth\DiscordRegistrationRequest;
use App\Models\Division;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DiscordRegistrationRequestTest extends TestCase
{
    use RefreshDatabase;

    private function validateUsername(string $username): ValidatorContract
    {
        $request = DiscordRegistrationRequest::create('/register', 'POST', [
            'username'    => $username,
            'division_id' => null,
        ]);

        return Validator::make($request->all(), $request->rules());
    }

    #[Test]
    public function username_shorter_than_four_characters_is_rejected()
    {
        foreach (['AL', 'Cam', 'Ryn'] as $username) {
            $validator = $this->validateUsername($username);

            $this->assertTrue($validator->errors()->has('username'), $username);
        }
    }

    #[Test]
    public function username_of_four_characters_is_allowed()
    {
        $validator = $this->validateUsername('Ryno');

        $this->assertFalse($validator->errors()->has('username'));
    }

    #[Test]
    public function username_starting_with_tr_is_allowed()
    {
        $validator = $this->validateUsername('Travis');

        $this->assertFalse($validator->errors()->has('username'));
    }

    #[Test]
    public function username_starting_with_other_rank_abbreviation_is_rejected()
    {
        $validator = $this->validateUsername('Sgtfoobar');

        $this->assertTrue($validator->errors()->has('username'));
        $this->assertStringContainsString('rank abbreviation', $validator->errors()->first('username'));
    }

    #[Test]
    public function username_starting_with_aod_prefix_is_still_rejected()
    {
        $validator = $this->validateUsername('AOD_something');

        $this->assertTrue($validator->errors()->has('username'));
        $this->assertStringContainsString('AOD_', $validator->errors()->first('username'));
    }

    #[Test]
    public function shutdown_division_is_rejected()
    {
        $division = Division::factory()->create(['shutdown_at' => now()]);

        $request = DiscordRegistrationRequest::create('/register', 'POST', [
            'username'    => 'ValidName',
            'division_id' => $division->id,
        ]);

        $validator = Validator::make($request->all(), $request->rules());

        $this->assertTrue($validator->errors()->has('division_id'));
    }

    #[Test]
    public function recruitable_division_is_accepted()
    {
        $division = Division::factory()->create();

        $request = DiscordRegistrationRequest::create('/register', 'POST', [
            'username'    => 'ValidName',
            'division_id' => $division->id,
        ]);

        $validator = Validator::make($request->all(), $request->rules());

        $this->assertFalse($validator->errors()->has('division_id'));
    }
}
