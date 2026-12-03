package com.lirocha.cleaningservices

import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class CatalogScreenTest {
 @get:Rule val compose = createAndroidComposeRule<MainActivity>()
 private fun waitFor(tag: String) {
  compose.waitUntil(timeoutMillis = 20_000) {
   compose.onAllNodes(hasTestTag(tag)).fetchSemanticsNodes().isNotEmpty()
  }
 }
 private fun tap(tag: String) = compose.onNodeWithTag(tag).performScrollTo().performClick()

 @Test fun sixServiceShortcutsOpenNativeDetails() {
  waitFor("service-5")
  compose.onNodeWithTag("home-photo").assertExists()
  val labels = listOf(
   "House Cleaning", "Commercial Cleaning", "Airbnb Cleaning", "Deep Cleaning",
   "Move-In / Move-Out Cleaning", "Post-Construction Cleaning"
  )
  labels.forEachIndexed { index, label ->
   compose.onNodeWithTag("service-$index").performScrollTo().assert(hasText(label)).performClick()
   compose.onNodeWithTag("screen-service").assertExists()
   compose.onNodeWithText(label).assertExists()
   if (index == 2) compose.onNodeWithTag("airbnb-photo").assertExists()
   compose.onNodeWithTag("continue").performScrollTo().assertIsNotEnabled()
   compose.onNodeWithTag("back").performClick()
   compose.onNodeWithTag("screen-home").assertExists()
  }
 }
}
