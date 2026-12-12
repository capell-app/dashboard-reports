<?php

declare(strict_types=1);

namespace Capell\DashboardReports\Tests;

use Capell\Bookings\Models\AppointmentRequest;
use Capell\Bookings\Policies\AppointmentRequestPolicy;
use Capell\Comments\Models\Comment;
use Capell\Comments\Policies\CommentPolicy;
use Capell\Core\Facades\CapellCore;
use Capell\Events\Models\EventRegistration;
use Capell\Events\Policies\EventRegistrationPolicy;
use Capell\Events\Support\EventModelRegistrar;
use Capell\FormBuilder\Models\Submission;
use Capell\FormBuilder\Policies\SubmissionPolicy;
use Capell\LiveChat\Models\LiveChatConversation;
use Capell\LiveChat\Policies\LiveChatConversationPolicy;
use Capell\Newsletter\Models\Subscriber;
use Capell\Newsletter\Policies\SubscriberPolicy;
use Capell\SiteMonitor\Models\SiteMonitorIncident;
use Capell\SiteMonitor\Policies\SiteMonitorIncidentPolicy;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * Dashboard Reports with the packages that add digest sections installed.
 * Their tables exist in every package test; the policies are the ones each
 * package's own provider registers.
 */
class DashboardReportsWithSectionPackagesTestCase extends DashboardReportsTestCase
{
    /** Bookings stores who booked against Customer Portal accounts, so its tables come too. */
    public const array SECTION_PACKAGES = ['capell-app/customer-portal', 'capell-app/bookings', 'capell-app/comments', 'capell-app/form-builder', 'capell-app/newsletter', 'capell-app/events', 'capell-app/site-monitor', 'capell-app/live-chat', 'capell-app/seo-suite', 'capell-app/url-manager'];

    protected function setUp(): void
    {
        parent::setUp();
        Gate::policy(AppointmentRequest::class, AppointmentRequestPolicy::class);
        Gate::policy(Comment::class, CommentPolicy::class);
        Gate::policy(Submission::class, SubmissionPolicy::class);
        Gate::policy(Subscriber::class, SubscriberPolicy::class);
        Gate::policy(EventRegistration::class, EventRegistrationPolicy::class);
        // Events stores who registered against a morph map, which its own provider registers.
        EventModelRegistrar::register();
        Gate::policy(SiteMonitorIncident::class, SiteMonitorIncidentPolicy::class);
        Gate::policy(LiveChatConversation::class, LiveChatConversationPolicy::class);
    }

    /**
     * @param  Application  $app
     */
    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);

        foreach (self::SECTION_PACKAGES as $package) {
            CapellCore::forcePackageInstalled($package);
        }
    }
}
