<?php

namespace Tests\Admin\Unit;

use App\Admin\Models\AdminUser;
use App\Private\Models\PrivateUser;
use App\Providers\AppServiceProvider;
use App\Public\Models\PublicUser;
use Illuminate\Database\ClassMorphViolationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use Tests\TestCase;

class MorphMapTest extends TestCase
{
    public function test_every_application_model_has_a_morph_alias(): void
    {
        $mapped = array_values(AppServiceProvider::morphMap());

        foreach ($this->applicationModels() as $model) {
            $this->assertContains($model, $mapped, "{$model} has no alias in AppServiceProvider::morphMap().");
        }
    }

    public function test_aliases_point_to_existing_models(): void
    {
        foreach (AppServiceProvider::morphMap() as $alias => $model) {
            $this->assertTrue(is_subclass_of($model, Model::class), "Alias {$alias} does not point to a model.");
        }
    }

    public function test_user_models_use_their_portal_aliases(): void
    {
        $this->assertSame('admin_user', (new AdminUser)->getMorphClass());
        $this->assertSame('office_user', (new PrivateUser)->getMorphClass());
        $this->assertSame('counter_user', (new PublicUser)->getMorphClass());
        $this->assertSame(PrivateUser::class, Relation::getMorphedModel('office_user'));
    }

    public function test_unmapped_models_cannot_be_stored_polymorphically(): void
    {
        $this->expectException(ClassMorphViolationException::class);

        (new class extends Model {})->getMorphClass();
    }

    /**
     * @return list<class-string<Model>>
     */
    private function applicationModels(): array
    {
        $models = [];

        foreach (File::allFiles(app_path()) as $file) {
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], $file->getRelativePathname());

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isSubclassOf(Model::class) && ! $reflection->isAbstract()) {
                $models[] = $class;
            }
        }

        $this->assertNotEmpty($models);

        return $models;
    }
}
