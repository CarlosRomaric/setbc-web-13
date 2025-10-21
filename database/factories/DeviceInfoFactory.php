<?php

namespace Database\Factories;

use App\Models\DeviceInfo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class DeviceInfoFactory extends Factory
{
    protected $model = DeviceInfo::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'user_id' => User::factory(),
            'device_name' => $this->faker->word(),
            'device_model' => $this->faker->randomElement(['iPhone 12', 'Samsung Galaxy S21', 'Google Pixel 6', 'Huawei P40', 'OnePlus 9']),
            'os_version' => $this->faker->randomElement(['Android 11', 'Android 12', 'iOS 15', 'iOS 16']),
            'app_version' => $this->faker->semver(),
            'fcm_token' => $this->faker->sha256,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Set device as Android.
     */
    public function android()
    {
        return $this->state([
            'os_version' => $this->faker->randomElement(['Android 11', 'Android 12', 'Android 13']),
        ]);
    }

    /**
     * Set device as iOS.
     */
    public function iOS()
    {
        return $this->state([
            'os_version' => $this->faker->randomElement(['iOS 15', 'iOS 16', 'iOS 17']),
        ]);
    }

    /**
     * Set specific device model.
     *
     * @param string $model
     * @return static
     */
    public function withModel($model)
    {
        return $this->state([
            'device_model' => $model,
        ]);
    }

    /**
     * Set specific OS version.
     *
     * @param string $version
     * @return static
     */
    public function withOsVersion($version)
    {
        return $this->state([
            'os_version' => $version,
        ]);
    }
}