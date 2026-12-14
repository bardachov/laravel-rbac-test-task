<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The API has no authentication, so the browser's same-origin policy is the
 * only thing between it and every web page open on the same machine. Laravel's
 * default CORS configuration switches that protection off ("*").
 */
class CorsTest extends TestCase
{
    use RefreshDatabase;

    private const FOREIGN_ORIGIN = 'https://evil.example';

    public function test_a_page_from_another_origin_is_not_allowed_to_read_the_api(): void
    {
        // The request itself is answered: CORS does not stop a request, it
        // tells the browser whether the page may see the answer. Without the
        // header the browser keeps the response from the page.
        $this->getJson('/api/users', ['Origin' => self::FOREIGN_ORIGIN])
            ->assertOk()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_a_preflight_from_another_origin_is_not_approved(): void
    {
        $user = User::factory()->create();

        // A PUT with a JSON body is not a "simple" request: the browser asks
        // first (OPTIONS) and sends the PUT only if the answer names the origin.
        $this->options("/api/users/{$user->id}/roles", [], [
            'Origin' => self::FOREIGN_ORIGIN,
            'Access-Control-Request-Method' => 'PUT',
            'Access-Control-Request-Headers' => 'content-type',
        ])->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_requests_that_need_no_preflight_cannot_assign_anything(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $url = "/api/users/{$user->id}/roles";

        // What a page can send without asking: a form post, or a POST with a
        // text/plain body. Neither gets past validation, because ids have to
        // be JSON integers and only a JSON body can carry those.
        // (Form fields are always strings, hence the cast.)
        $this->call('POST', $url, ['role_ids' => [(string) $role->id]], server: ['HTTP_ORIGIN' => self::FOREIGN_ORIGIN])
            ->assertUnprocessable();

        $this->call('POST', $url, server: ['HTTP_ORIGIN' => self::FOREIGN_ORIGIN, 'CONTENT_TYPE' => 'text/plain'], content: json_encode(['role_ids' => [$role->id]]))
            ->assertUnprocessable();

        $this->assertDatabaseMissing('role_user', ['user_id' => $user->id]);
    }

    public function test_an_origin_listed_in_the_configuration_is_allowed(): void
    {
        config(['cors.allowed_origins' => ['https://app.example.com']]);

        $this->getJson('/api/users', ['Origin' => 'https://app.example.com'])
            ->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com');

        // With a single allowed origin the header always names that origin. It
        // does not match the page that asked, so the browser still refuses.
        $this->getJson('/api/users', ['Origin' => self::FOREIGN_ORIGIN])
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example.com');
    }
}
