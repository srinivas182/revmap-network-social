<?php

declare(strict_types=1);

namespace App\Platform\Modules;

use App\Platform\Answers\ProvidesAnswers;
use App\Platform\Features\Audience;
use App\Platform\Features\Feature;
use App\Platform\Find\ProvidesFinds;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Known\ProvidesKnown;
use App\Platform\Launch\ProvidesGates;
use App\Platform\Moments\ProvidesMoments;
use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Regions\ProvidesRegion;
use App\Platform\Reports\ProvidesFigures;
use App\Platform\Roles\OpensPages;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Settings\SettingDefinition;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Speed\ProvidesSpeed;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\SensitiveChange;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use ReflectionClass;

/**
 * One self-contained part of the platform.
 *
 * A module owns its folder: routes, migrations, pages, settings, switches and
 * tests. Other modules may only use its Contracts and Events folders. The
 * registry finds modules by folder, so adding or deleting one never means
 * editing another.
 */
abstract class Module
{
    /** Short, permanent name used in the database and in addresses. */
    abstract public function key(): string;

    abstract public function name(): string;

    abstract public function description(): string;

    /** Core modules hold the platform up and cannot be switched off. */
    public function isCore(): bool
    {
        return false;
    }

    /** @return list<Feature> */
    public function features(): array
    {
        return [];
    }

    /** @return list<SettingDefinition> */
    public function settings(): array
    {
        return [];
    }

    /** @return list<MenuItem> lines for one role; Admin lines come from menu() */
    public function menuFor(RoleContext $role): array
    {
        return $role->role === Role::Admin ? $this->menu() : [];
    }

    /** @return list<MenuItem> lines for SRE Admin */
    public function menu(): array
    {
        return [];
    }

    /**
     * Event name => classes with a handle(RecordedEvent) method.
     *
     * @return array<string, list<class-string>>
     */
    public function listeners(): array
    {
        return [];
    }

    /** @return list<class-string<Command>> */
    public function commands(): array
    {
        return [];
    }

    /**
     * Contract => the class in this module that fulfils it.
     *
     * @return array<class-string, class-string>
     */
    public function bindings(): array
    {
        return [];
    }

    /** Work that runs by the clock. */
    public function schedule(Schedule $schedule): void {}

    /** Runs once when the application starts, for anything the lists above cannot say. */
    public function boot(): void {}

    /** @return class-string<ProvidesOverview>|null numbers and jobs for the Admin dashboard */
    public function overview(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesFigures>|null what this module adds to the reports of SRE */
    public function figures(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesToday>|null numbers and jobs for the first page of each role */
    public function today(): ?string
    {
        return null;
    }

    /** Who sees the module before anyone changes its switch. */
    public function defaultAudience(): Audience
    {
        return Audience::Off;
    }

    /** @return class-string<ProvidesWork>|null what waits for a decision by SRE */
    public function work(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesFinds>|null what SRE can find here with the search at the top */
    public function finds(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesAnswers>|null what this module can tell the assistant */
    public function answers(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesMoments>|null when a campaign fits someone */
    public function moments(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesKnown>|null people whom a member knows from this part, for their address book */
    public function known(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesSkills>|null what the assistant can look up and do here for someone in the back office */
    public function skills(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesHelp>|null what this module notices, explains and writes for a person */
    public function help(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesGates>|null what this module checks before the launch */
    public function launch(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesRegion>|null what this module knows about a region that is about to open */
    public function region(): ?string
    {
        return null;
    }

    /** @return array<string, class-string<OpensPages>> the first word of an address, and who knows which role its pages are for */
    public function opens(): array
    {
        return [];
    }

    /** @return class-string<ProvidesSamples>|null made-up people and homes for a test server */
    public function samples(): ?string
    {
        return null;
    }

    /** @return class-string<ProvidesSpeed>|null how this module times its own work in a load test */
    public function speed(): ?string
    {
        return null;
    }

    /**
     * Changes that a second person must agree to.
     *
     * @return array<string, class-string<SensitiveChange>>
     */
    public function sensitive(): array
    {
        return [];
    }

    /** Switch that turns the whole module on or off. */
    final public function switchKey(): string
    {
        return 'module.'.$this->key();
    }

    final public function path(string $path = ''): string
    {
        $folder = dirname((string) (new ReflectionClass($this))->getFileName());

        return $path === '' ? $folder : $folder.'/'.$path;
    }
}
