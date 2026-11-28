<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Post;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/catalog.json'), true, flags: JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($data) {
            $editor = $this->account('catalog-editor', 'Jordan', 'Catalog', 'admin');
            $categories = [];
            foreach ($data['categories'] as $row) {
                $categories[$row['id']] = Category::firstOrCreate(Arr::only($row, ['name', 'type']), Arr::only($row, ['commission_rate']));
            }
            foreach (['Accommodation host', 'Restaurant operator', 'Independent guide', 'Activity operator'] as $name) {
                Category::firstOrCreate(['name' => $name, 'type' => 'provider']);
            }
            $destinations = [];
            foreach ($data['destinations'] as $row) {
                $place = Destination::firstOrCreate(['name' => $row['name'], 'governorate' => $row['governorate']], [
                    ...Arr::only($row, ['description', 'history', 'famous_for', 'latitude', 'longitude', 'entry_fee', 'recommended_duration']),
                    'category_id' => $categories[strtolower($row['category'])]->id, 'created_by' => $editor->id,
                ]);
                $destinations[$row['id']] = $place;
                $this->image($place, $row['image'] ?? null);
            }
            $providers = [];
            foreach ($data['providers'] as $row) {
                $owner = $this->account($row['id'], $row['business_name'], 'Catalog demo', 'provider');
                $providers[$row['id']] = ProviderProfile::firstOrCreate(['user_id' => $owner->id], [
                    ...Arr::only($row, ['provider_type', 'business_name', 'description', 'experience_years', 'governorate']),
                    'license_number' => $row['license_number'] ?? 'DEMO-'.strtoupper($row['id']),
                    'license_path' => 'examples/catalog-license-unavailable.pdf',
                    'license_expiry_date' => now()->addYears(5)->toDateString(), 'verification_status' => 'approved',
                ]);
            }
            $services = [];
            foreach ($data['services'] as $row) {
                $provider = $providers[$row['provider_id']];
                $service = Service::firstOrCreate(['provider_id' => $provider->id, 'name' => $row['name']], [
                    ...Arr::only($row, ['description', 'price', 'pricing_type', 'booking_type', 'max_participants', 'duration_minutes', 'requirements']),
                    'service_type' => strtolower($row['service_type']), 'category_id' => $categories[$row['category_id']]->id,
                    'destination_id' => $destinations[$row['destination_id']]->id, 'status' => 'active',
                ]);
                $services[$row['id']] = $service;
                $this->image($service, $row['image'] ?? null);
            }
            foreach ($data['resources'] as $row) {
                $providers[$row['provider_id']]->resources()->firstOrCreate([
                    'name' => $row['name'], 'service_id' => isset($row['service_id']) ? $services[$row['service_id']]->id : null,
                ], Arr::only($row, ['resource_type', 'capacity', 'price', 'price_mode', 'status']));
            }
            foreach ($data['availability'] as $row) {
                $service = $services[$row['service_id']];
                $service->availabilityRules()->firstOrCreate([
                    'provider_id' => $service->provider_id, 'destination_id' => $service->destination_id,
                    'availability_type' => 'recurring', 'day_of_week' => $row['day_of_week'], 'resource_id' => null,
                ], Arr::only($row, ['start_time', 'end_time', 'capacity', 'is_available', 'is_active']));
            }
            foreach ($data['providerLanguages'] as $row) {
                $providers[$row['provider_id']]->languages()->firstOrCreate(['language_code' => $row['language_code']]);
            }
            foreach ($data['providerDestinations'] as $row) {
                $providers[$row['provider_id']]->destinationAssignments()->firstOrCreate(['destination_id' => $destinations[$row['destination_id']]->id]);
            }
            $posts = [];
            foreach ($data['posts'] as $row) {
                $company = isset($row['provider_id']) ? $providers[$row['provider_id']] : null;
                $author = $company ? $company->user : $this->account('community-'.$row['user_id'], $row['author'], ' ', 'tourist');
                $post = Post::firstOrCreate(['user_id' => $author->id, 'content' => $row['content']], [
                    'provider_id' => $company?->id, 'destination_id' => isset($row['destination_id']) ? $destinations[$row['destination_id']]->id : null,
                    'parent_id' => isset($row['parent_id']) ? $posts[$row['parent_id']]->id : null,
                    'post_type' => $row['post_type'], 'status' => 'published',
                ]);
                $posts[$row['id']] = $post;
                foreach ($row['images'] as $index => $file) {
                    $post->media()->firstOrCreate(['image_path' => 'jordan/assets/'.$file], ['sort_order' => $index, 'is_primary' => $index === 0]);
                }
            }
        });
    }

    private function account(string $slug, string $firstName, string $lastName, string $role): User
    {
        $account = User::firstOrNew(['email' => $slug.'@catalog.example.test']);
        if (! $account->exists) {
            $account->forceFill(['first_name' => $firstName, 'last_name' => $lastName,
                'password' => Str::random(64), 'role' => $role])->save();
        }

        return $account;
    }

    private function image(Destination|Service $record, ?string $name): void
    {
        if ($name) {
            $record->media()->firstOrCreate(['image_path' => 'jordan/assets/'.$name], ['is_primary' => true]);
        }
    }
}
