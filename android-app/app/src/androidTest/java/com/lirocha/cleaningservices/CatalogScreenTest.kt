package com.lirocha.cleaningservices

import android.content.pm.ActivityInfo
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class CatalogScreenTest {
 @get:Rule val compose = createAndroidComposeRule<MainActivity>()

 @Test fun nativeSelectionSurvivesRotationAndDraftRemainsLocal() {
  val grid = compose.onNodeWithTag("catalog-grid")
  fun reveal(matcher: SemanticsMatcher) {
   compose.waitUntil(timeoutMillis = 20_000) {
    try {
     grid.performScrollToNode(matcher)
     true
    } catch (_: AssertionError) { false }
   }
  }
  try {
   reveal(hasText("Select Residential Cleaning"))
   grid.performScrollToNode(hasTestTag("draft-review"))
   compose.onNodeWithTag("save-draft").assertIsNotEnabled()
   grid.performScrollToNode(hasText("Select Residential Cleaning"))
   compose.onNodeWithText("Select Residential Cleaning").performClick().assertIsSelected()
   grid.performScrollToNode(hasTestTag("city-Manchester"))
   compose.onNodeWithTag("city-Manchester").performClick().assertIsSelected()
   compose.activityRule.scenario.onActivity { it.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_LANDSCAPE }
   compose.waitUntil(timeoutMillis = 15_000) {
    compose.activity.resources.configuration.orientation == android.content.res.Configuration.ORIENTATION_LANDSCAPE
   }
   grid.performScrollToNode(hasTestTag("draft-review"))
   compose.onNodeWithText("Service: Residential Cleaning").assertExists()
   compose.onNodeWithText("City: Manchester").assertExists()
   compose.onNodeWithTag("save-draft").assertIsEnabled().performClick()
   reveal(hasTestTag("saved-draft"))
   compose.onNodeWithText("This is a local draft. Nothing was sent to Li Rocha Cleaning Services.").assertExists()
   compose.activityRule.scenario.recreate()
   reveal(hasTestTag("saved-draft"))
   compose.onNodeWithText("Manchester · Residential Cleaning").assertExists()
   compose.onNodeWithText("Delete draft").performClick()
   compose.waitUntil(timeoutMillis = 10_000) {
    compose.onAllNodes(hasTestTag("saved-draft")).fetchSemanticsNodes().isEmpty()
   }
  } finally {
   compose.activityRule.scenario.onActivity { it.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_UNSPECIFIED }
  }
 }
}
