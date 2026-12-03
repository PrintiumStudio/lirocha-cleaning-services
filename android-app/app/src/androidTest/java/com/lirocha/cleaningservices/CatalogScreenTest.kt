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
   reveal(hasTestTag("service-0"))
   grid.performScrollToNode(hasTestTag("draft-review"))
   compose.onNodeWithTag("save-draft").assertIsNotEnabled()
   grid.performScrollToNode(hasTestTag("service-0"))
   compose.onNodeWithTag("service-0").performClick()
   grid.performScrollToNode(hasTestTag("city-Manchester"))
   compose.onNodeWithTag("city-Manchester").performClick().assertIsSelected()
   compose.activityRule.scenario.onActivity { it.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_LANDSCAPE }
   compose.waitUntil(timeoutMillis = 15_000) {
    compose.activity.resources.configuration.orientation == android.content.res.Configuration.ORIENTATION_LANDSCAPE
   }
   grid.performScrollToNode(hasTestTag("draft-review"))
   compose.onNodeWithText("Service: House Cleaning").assertExists()
   compose.onNodeWithText("City: Manchester").assertExists()
   compose.onNodeWithTag("save-draft").assertIsEnabled().performClick()
   reveal(hasTestTag("saved-draft"))
   compose.onNodeWithText("This is a local draft. Nothing was sent to Li Rocha Cleaning Services.").assertExists()
   compose.activityRule.scenario.recreate()
   reveal(hasTestTag("saved-draft"))
   compose.onNodeWithText("Manchester · House Cleaning").assertExists()
   compose.onNodeWithText("Delete draft").performClick()
   compose.waitUntil(timeoutMillis = 10_000) {
    compose.onAllNodes(hasTestTag("saved-draft")).fetchSemanticsNodes().isEmpty()
   }
  } finally {
   compose.activityRule.scenario.onActivity { it.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_UNSPECIFIED }
  }
 }

 @Test fun fiveServiceShortcutsSelectAndAdvanceToCities() {
  val grid = compose.onNodeWithTag("catalog-grid")
  val labels = listOf("House Cleaning", "Commercial Cleaning", "Airbnb Cleaning", "Deep Cleaning", "Move-In / Move-Out Cleaning")
  compose.waitUntil(timeoutMillis = 20_000) {
   try {
    grid.performScrollToNode(hasTestTag("service-0"))
    true
   } catch (_: AssertionError) { false }
  }
  labels.forEachIndexed { index, label ->
   grid.performScrollToNode(hasTestTag("service-$index"))
   compose.onNodeWithTag("service-$index").assert(hasText(label)).performClick()
   compose.onNodeWithTag("city-heading").assertIsDisplayed()
   grid.performScrollToNode(hasTestTag("draft-review"))
   compose.onNodeWithText("Service: $label").assertExists()
  }
 }
}
