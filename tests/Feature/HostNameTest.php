<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The API answers only to the host names it is known by (RefuseUnknownHosts).
 *
 * This closes DNS rebinding: a page on evil.example points its own name at
 * 127.0.0.1 and then talks to the API as "evil.example:8000". For the browser
 * those are same-origin requests, so neither CORS nor the Origin check in
 * RefuseCrossOriginWrites has anything to object to.
 */
class HostNameTest extends TestCase
{
    use RefreshDatabase;

    private const REBOUND = 'http://evil.example:8000';

    public function test_a_host_name_the_application_does_not_know_is_refused_on_every_route(): void
    {
        User::factory()->create();

        $this->getJson(self::REBOUND.'/api/users')
            ->assertStatus(400)
            ->assertExactJson(['message' => 'Unknown host name. The API answers to localhost, 127.0.0.1 and the host of APP_URL.']);

        $this->get(self::REBOUND.'/')->assertStatus(400);
        $this->get(self::REBOUND.'/up')->assertStatus(400);
    }

    public function test_a_rebound_page_cannot_write_although_its_origin_matches_its_host(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        // Origin and Host agree, so this looks like a page of the API itself.
        $this->postJson(self::REBOUND."/api/users/{$user->id}/roles", ['role_ids' => [$role->id]], ['Origin' => self::REBOUND])
            ->assertStatus(400);

        $this->assertDatabaseMissing('role_user', ['user_id' => $user->id]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function knownAddresses(): array
    {
        return [
            'localhost' => ['http://localhost:8000'],
            'in capitals' => ['http://LOCALHOST:8000'],
            'the loopback address' => ['http://127.0.0.1:8000'],
            'the IPv6 loopback address' => ['http://[::1]:8000'],
            'the host of APP_URL' => ['https://api.example.com'],
        ];
    }

    #[DataProvider('knownAddresses')]
    public function test_the_names_of_this_machine_and_the_host_of_app_url_are_known(string $address): void
    {
        config(['app.url' => 'https://api.example.com']);

        $this->getJson($address.'/api/users')->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function lookalikes(): array
    {
        return [
            'a known name as a subdomain of a foreign one' => ['http://localhost.evil.example:8000'],
            'a subdomain of the host of APP_URL' => ['https://evil.api.example.com'],
            'the host of APP_URL as a prefix' => ['https://api.example.com.evil.example'],
        ];
    }

    #[DataProvider('lookalikes')]
    public function test_a_name_that_only_resembles_a_known_one_is_refused(string $address): void
    {
        config(['app.url' => 'https://api.example.com']);

        $this->getJson($address.'/api/users')->assertStatus(400);
    }
}
