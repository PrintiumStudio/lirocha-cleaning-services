package com.synmeron.admin

import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class AdminFlowTest {
    @get:Rule val rule = createAndroidComposeRule<MainActivity>()

    private fun tap(tag: String) { rule.onNodeWithTag(tag).performScrollTo().performClick() }

    @Test fun ownerWorksFromEstimateToInspection() {
        rule.onNodeWithText("Enter as Owner").performScrollTo().performClick()
        tap("create-A-101")
        tap("slot-A-101-MORNING")
        tap("assign-A-101")
        tap("inspect-A-101")
        rule.onNodeWithTag("inspected-A-101").performScrollTo().assertIsDisplayed()
        rule.onNodeWithTag("create-A-101").assertDoesNotExist()
    }

    @Test fun viewerSeesOnlySelectedWorkspaceAndNoWriteControls() {
        rule.onNodeWithText("Workspace B").performScrollTo().performClick()
        rule.onNodeWithText("Enter as Viewer").performScrollTo().performClick()
        rule.onNodeWithText("Sample apartment").performScrollTo().assertIsDisplayed()
        rule.onNodeWithText("Sample residence").assertDoesNotExist()
        rule.onNodeWithText("Create service").assertDoesNotExist()
    }

    @Test fun conflictingScheduleDoesNotAdvanceSecondService() {
        rule.onNodeWithText("Enter as Staff").performScrollTo().performClick()
        tap("create-A-101")
        tap("slot-A-101-MORNING")
        tap("create-A-102")
        tap("slot-A-102-MORNING")
        rule.onNodeWithText("Another service occupies this slot.").performScrollTo().assertIsDisplayed()
        rule.onNodeWithTag("slot-A-102-MIDDAY").performScrollTo().assertIsDisplayed()
    }

    @Test fun signOutAndActivityRecreationClearTheTrainingSession() {
        rule.onNodeWithText("Enter as Owner").performScrollTo().performClick()
        tap("create-A-101")
        rule.onNodeWithText("Sign out").performScrollTo().performClick()
        rule.onNodeWithText("Training Workspace A").assertDoesNotExist()
        rule.onNodeWithText("Enter as Owner").performScrollTo().performClick()
        rule.onNodeWithTag("create-A-101").performScrollTo().assertIsDisplayed()
        tap("create-A-101")
        rule.activityRule.scenario.recreate()
        rule.onNodeWithText("Enter as Owner").performScrollTo().assertIsDisplayed()
        rule.onNodeWithText("Training Workspace A").assertDoesNotExist()
    }
}
