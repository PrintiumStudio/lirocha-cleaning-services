package com.synmeron.admin.ui

import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import com.synmeron.admin.MainActivity
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class AppShellTest {
    @get:Rule val rule = createAndroidComposeRule<MainActivity>()
    private fun go(destination: Destination) {
        rule.onNodeWithTag("nav_" + destination.name).performScrollTo().performClick()
        rule.onNodeWithTag("screen_" + destination.name).assertExists()
    }
    @Test fun dashboardAndPreview() {
        rule.onNodeWithTag("preview_status").assertExists()
        rule.onNodeWithTag("screen_DASHBOARD").assertExists()
        rule.onNodeWithTag("unavailable").assertExists()
    }
    @Test fun crmAndAgenda() { go(Destination.CRM); go(Destination.AGENDA) }
    @Test fun modulesCatalog() {
        go(Destination.MODULES)
        rule.onNodeWithTag("module_crm").assertExists()
        rule.onNodeWithTag("module_smart-ai").performScrollTo().assertIsDisplayed()
    }
    @Test fun helenaAndSyncUnavailable() {
        go(Destination.HELENA); rule.onNodeWithTag("detail_HELENA").assertExists()
        go(Destination.SYNC); rule.onNodeWithTag("detail_SYNC").assertExists()
    }
    @Test fun themeAndRecreation() {
        go(Destination.SETTINGS)
        rule.onNodeWithTag("theme_toggle").performScrollTo().performClick()
        rule.activityRule.scenario.recreate()
        rule.onNodeWithTag("screen_SETTINGS").assertExists()
    }
}
