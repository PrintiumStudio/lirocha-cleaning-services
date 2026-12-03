package com.lirocha.cleaningservices

import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import android.content.pm.ActivityInfo
import android.content.res.Configuration

@RunWith(AndroidJUnit4::class)
class ClientNavigationTest {
 @get:Rule val compose = createAndroidComposeRule<MainActivity>()
 private fun waitFor(tag: String) {
  compose.waitUntil(timeoutMillis = 20_000) {
   compose.onAllNodes(hasTestTag(tag)).fetchSemanticsNodes().isNotEmpty()
  }
 }
 private fun tap(tag: String) = compose.onNodeWithTag(tag).performScrollTo().performClick()

 @Test fun nativeBackReturnsToOriginAndTabsDoNotPromiseOnlineAccess() {
  waitFor("service-0")
  compose.onNodeWithTag("tab-services").performClick()
  tap("service-0")
  compose.activityRule.scenario.onActivity { it.onBackPressedDispatcher.onBackPressed() }
  compose.onNodeWithTag("screen-services").assertExists()
  compose.onNodeWithTag("tab-visits").performClick()
  compose.onNodeWithText("Visit tracking is not available", substring = true).assertExists()
  compose.onNodeWithTag("tab-account").performClick()
  compose.onNodeWithText("Sign-in is not available", substring = true).assertExists()
 }
 @Test fun postConstructionSelectionSurvivesRotationAndDraftStaysLocal() {
  waitFor("service-5")
  try {
   tap("service-5")
   tap("city-picker")
   compose.onNodeWithTag("city-Manchester").performClick()
   tap("continue")
   compose.activityRule.scenario.onActivity { it.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_LANDSCAPE }
   compose.waitUntil(timeoutMillis = 15_000) {
    compose.activity.resources.configuration.orientation == Configuration.ORIENTATION_LANDSCAPE
   }
   compose.onNodeWithTag("summary-service").assertTextEquals("Post-Construction Cleaning")
   compose.onNodeWithTag("summary-city").assertTextEquals("Manchester")
   tap("save-draft")
   waitFor("saved-draft")
   compose.onNodeWithText("Nothing was sent", substring = true).assertExists()
   compose.activityRule.scenario.recreate()
   waitFor("saved-draft")
   compose.onNodeWithTag("summary-service").assertTextEquals("Post-Construction Cleaning")
   compose.onNodeWithText("Delete draft").performScrollTo().performClick()
   compose.waitUntil(timeoutMillis = 10_000) {
    compose.onAllNodes(hasTestTag("saved-draft")).fetchSemanticsNodes().isEmpty()
   }
  } finally {
   compose.activityRule.scenario.onActivity { it.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_UNSPECIFIED }
  }
 }
}
