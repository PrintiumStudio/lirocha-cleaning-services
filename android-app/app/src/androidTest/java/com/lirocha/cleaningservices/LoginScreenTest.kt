package com.lirocha.cleaningservices

import android.content.pm.ActivityInfo
import android.content.res.Configuration
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith

@RunWith(AndroidJUnit4::class)
class LoginScreenTest {
 @get:Rule val compose = createAndroidComposeRule<MainActivity>()
 private val demoCode = "DEMO-LIROCHA-2026" // Synthetic UI test input, not a valid portal credential.

 private fun openLogin() {
  compose.onNodeWithTag("tab-account").performClick()
  compose.onNodeWithTag("open-sign-in").performScrollTo().performClick()
  compose.onNodeWithTag("screen-login").assertExists()
 }
 @Test fun codeVisibilityAndDisabledSubmission() {
  openLogin()
  compose.onNodeWithTag("login-photo").assertExists()
  compose.onNodeWithTag("login-code").performScrollTo().performTextInput(demoCode)
  compose.onNodeWithContentDescription("Show access code").performClick()
  compose.onNodeWithContentDescription("Hide access code").assertExists()
  compose.onNodeWithTag("login-code").assert(hasText(demoCode))
  compose.onNodeWithContentDescription("Hide access code").performClick()
  compose.onNodeWithContentDescription("Show access code").assertExists()
  compose.onNodeWithTag("submit-login").assertIsNotEnabled()
 }
 @Test fun rotationClearsCodeAndGuestReturnsToHome() {
  openLogin()
  compose.onNodeWithTag("login-code").performScrollTo().performTextInput(demoCode)
  compose.onNodeWithContentDescription("Show access code").performClick()
  try {
   compose.activityRule.scenario.onActivity { it.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_LANDSCAPE }
   compose.waitUntil(timeoutMillis = 15_000) {
    compose.activity.resources.configuration.orientation == Configuration.ORIENTATION_LANDSCAPE
   }
   compose.onNodeWithTag("screen-login").assertExists()
   compose.onNodeWithContentDescription("Show access code").assertExists()
   compose.onNodeWithTag("login-code").assert(!hasText(demoCode))
   compose.onNodeWithTag("continue-guest").performScrollTo().performClick()
   compose.onNodeWithTag("screen-home").assertExists()
  } finally {
   compose.activityRule.scenario.onActivity { it.requestedOrientation = ActivityInfo.SCREEN_ORIENTATION_UNSPECIFIED }
  }
 }
}
