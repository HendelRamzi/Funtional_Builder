<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Althinect\FilamentSpatieRolesPermissions\Concerns\HasSuperAdmin;
use App\Http\InterfaceLocale;
use App\Modules\AccessControl\Domain\AccessPermission;
use App\Modules\FunctionalDocuments\Infrastructure\Eloquent\FunctionalDocument;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'is_active', 'created_by'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use HasSuperAdmin { checkPermissionTo as protected checkSpatiePermissionTo; }

    protected $attributes = ['is_active' => true];

    /** Bloque aussi les permissions Spatie directes pour un compte desactive. */
    public function checkPermissionTo(mixed $permission, ?string $guardName = null): bool
    {
        return $this->is_active && $this->checkSpatiePermissionTo($permission, $guardName);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->can(AccessPermission::PanelAccess->value);
    }

    public function preferredLocale(): string
    {
        return (InterfaceLocale::tryFrom($this->preferred_locale ?? '') ?? InterfaceLocale::French)->value;
    }

    public function assignedDocuments(): BelongsToMany
    {
        return $this->belongsToMany(FunctionalDocument::class, 'functional_document_user')->withPivot('assigned_by')->withTimestamps();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }
}
