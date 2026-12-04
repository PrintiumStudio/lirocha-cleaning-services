package com.synmeron.admin

import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import org.junit.Assert.*
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import java.net.URL
import javax.net.ssl.HttpsURLConnection
import org.json.JSONObject

@RunWith(AndroidJUnit4::class)
class ConnectedAdminTest {
    @get:Rule val rule = createAndroidComposeRule<MainActivity>()
    private val args get() = InstrumentationRegistry.getArguments()
    private fun pw(key: String): String = requireNotNull(args.getString(key)).also { require(it.isNotEmpty()) }
    private fun waitText(text: String) {
        rule.waitUntil(35_000) { rule.onAllNodesWithText(text).fetchSemanticsNodes().isNotEmpty() }
    }

    @Test fun realLabOwnerCanReadAndSignOut() {
        rule.onNodeWithText("Lab email").performScrollTo().performTextInput("owner@example.invalid")
        rule.onNodeWithText("Lab password").performScrollTo().performTextInput(pw("pwA"))
        rule.onNodeWithText("Sign in to lab").performScrollTo().performClick()
        waitText("Workspace A · Owner")
        assertTrue(rule.onAllNodesWithText("Accepted estimates:", substring = true).fetchSemanticsNodes().isNotEmpty())
        rule.onNodeWithText("Sign out").performScrollTo().performClick()
        waitText("Signed out.")
        rule.onNodeWithText("Workspace A · Owner").assertDoesNotExist()
    }

    @Test fun nativeTransportReadsBothTenantsAndRefusesWrongIdentity() {
        val (a, b) = LabConnection.endpoints
        assertNotEquals(a.tenantId, b.tenantId)
        val aClient = AdminConnection(a)
        val bClient = AdminConnection(b)
        val av = aClient.login("owner@example.invalid", pw("pwA"))
        val bv = bClient.login("owner@example.invalid", pw("pwB"))
        assertTrue(av.starts.isNotEmpty())
        assertTrue(bv.starts.isNotEmpty())
        val invalid = AdminConnection(a.copy(tenantId = b.tenantId))
        assertTrue(runCatching { invalid.login("owner@example.invalid", pw("pwA")) }.exceptionOrNull() is LabUnavailable)
        assertTrue(aClient.logout())
        assertTrue(bClient.logout())
        assertTrue(runCatching { aClient.load() }.isFailure)
    }

    @Test fun liveTokensAreTenantBoundAndServerRevokesOnLogout() {
        val (a, b) = LabConnection.endpoints
        val (code, login) = call(a, "auth/login", json = JSONObject().put("email", "viewer@example.invalid").put("password", pw("pwViewer")).toString())
        assertEquals(200, code)
        val token = JSONObject(login).getString("token")
        try {
            assertEquals("viewer", JSONObject(call(a, "me", token).second).getString("role"))
            assertTrue(call(b, "me", token).first in setOf(401, 403))
            assertEquals(405, call(a, "admin/inventory/product", token, "{}").first)
            if (args.getString("ops") == "1") {
                assertEquals(400, call(a, "admin/jobs", token, "{}").first)
                val body = JSONObject().put("estimate_id", requireNotNull(args.getString("estimate")).toLong()).toString()
                assertEquals(403, call(a, "admin/jobs", token, body).first)
            } else {
                assertEquals(405, call(a, "admin/jobs", token, "{}").first)
            }
        } finally { assertEquals(200, call(a, "auth/logout", token, "{}").first) }
        assertTrue(call(a, "me", token).first in setOf(401, 403))
    }

    @Test fun connectionFailureDoesNotGiveBackCachedData() {
        val a = LabConnection.endpoints.first()
        val closed = AdminConnection(a.copy(tls = javax.net.ssl.SSLContext.getDefault().socketFactory))
        assertTrue(runCatching { closed.login("owner@example.invalid", pw("pwA")) }.exceptionOrNull() is LabUnavailable)
        assertTrue(runCatching { closed.load() }.exceptionOrNull() is LabUnavailable)
    }

    private fun call(endpoint: LabEndpoint, route: String, token: String? = null, json: String? = null): Pair<Int, String> {
        val connection = URL("https://127.0.0.1:${endpoint.port}/api/v1/$route").openConnection() as HttpsURLConnection
        try {
            connection.sslSocketFactory = endpoint.tls
            connection.instanceFollowRedirects = false
            connection.connectTimeout = 5_000
            connection.readTimeout = 10_000
            token?.let { connection.setRequestProperty("Authorization", "Bearer $it") }
            if (json != null) {
                connection.requestMethod = "POST"
                connection.setRequestProperty("Content-Type", "application/json")
                connection.doOutput = true
                connection.outputStream.use { it.write(json.toByteArray(Charsets.UTF_8)) }
            }
            val code = connection.responseCode
            val body = if (code == 200) connection.inputStream.bufferedReader().use { it.readText() } else ""
            return code to body
        } finally { connection.disconnect() }
    }
}
