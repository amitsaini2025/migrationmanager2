<?php

namespace Tests\Unit\Models;

use App\Models\ActivitiesLog;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

class ActivitiesLogLegacyActionFeedSubjectTest extends TestCase
{
    public function test_detects_action_and_followup_subjects(): void
    {
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('Set action for Jane Staff'));
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('Set followup for Jane Staff'));
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('Updated action for Jane Staff'));
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('completed action for Jane Staff'));
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('Action completed for Jane Staff'));
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('New action assigned for Jane Staff'));
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('deleted action for Jane Staff'));
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('deleted completed action for Jane Staff'));
        $this->assertTrue(ActivitiesLog::isLegacyActionFeedSubject('deleted action '));
    }

    public function test_rejects_unrelated_subjects(): void
    {
        $this->assertFalse(ActivitiesLog::isLegacyActionFeedSubject(null));
        $this->assertFalse(ActivitiesLog::isLegacyActionFeedSubject(''));
        $this->assertFalse(ActivitiesLog::isLegacyActionFeedSubject('added note'));
        $this->assertFalse(ActivitiesLog::isLegacyActionFeedSubject('Uploaded email: hello'));
        $this->assertFalse(ActivitiesLog::isLegacyActionFeedSubject('Invoice created'));
        $this->assertFalse(ActivitiesLog::isLegacyActionFeedSubject('added document'));
    }

    public function test_action_writers_and_activity_tab_fallback_stay_wired(): void
    {
        $followups = (string) file_get_contents(app_path('Traits/ClientCrmFollowups.php'));
        $assignee = (string) file_get_contents(app_path('Http/Controllers/CRM/AssigneeController.php'));
        $blade = (string) file_get_contents(resource_path('views/crm/clients/tabs/partials/_activity_item.blade.php'));
        $feedJs = (string) file_get_contents(public_path('js/crm/clients/tabs/activity-feed.js'));
        $feedLoader = (string) file_get_contents(public_path('js/crm/clients/detail-feed-loader.js'));
        $detailMain = (string) file_get_contents(public_path('js/crm/clients/detail-main.js'));

        Assert::assertStringContainsString("\$objs->activity_type = 'activity';", $followups);
        Assert::assertStringContainsString("\$activityLog->activity_type = 'activity';", $followups);
        Assert::assertStringContainsString("\$objs->activity_type = 'activity';", $assignee);
        Assert::assertStringContainsString("\$completionLog->activity_type = 'activity';", $assignee);
        Assert::assertStringContainsString("\$newActionLog->activity_type = 'activity';", $assignee);
        Assert::assertStringContainsString('ActivitiesLog::isLegacyActionFeedSubject', $blade);
        Assert::assertStringContainsString('activity-type-activity', $blade);
        Assert::assertStringContainsString('function isLegacyActionFeedSubject', $feedJs);
        Assert::assertStringContainsString('isTypedActivityFeedItem', $feedJs);
        Assert::assertStringContainsString('set action for|set followup for', $feedLoader);
        Assert::assertStringContainsString('set action for|set followup for', $detailMain);
    }
}
