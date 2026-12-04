package com.synmeron.admin

import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import org.junit.Assert.*
import org.junit.Rule
import org.junit.Test
import org.junit.runner.RunWith
import java.util.concurrent.Executors
import java.util.concurrent.TimeUnit

@RunWith(AndroidJUnit4::class)
class AdminOperationsFlowTest {
    @get:Rule val rule = createAndroidComposeRule<MainActivity>()
    private val args get() = InstrumentationRegistry.getArguments()
    private fun str(label: String) = requireNotNull(args.getString(label))
    private fun id(label: String) = str(label).toLong()

    private fun owner() = AdminConnection(LabConnection.endpoints.first()).also {
        it.login("owner@example.invalid", str("pwA"))
    }
    private fun tap(text: String) { rule.onNodeWithText(text).performScrollTo().performClick() }
    private fun waitText(text: String, substring: Boolean = false) {
        rule.waitUntil(35_000) { rule.onAllNodesWithText(text, substring = substring).fetchSemanticsNodes().isNotEmpty() }
    }
    private fun field(label: String, value: String) {
        rule.onNode(hasSetTextAction() and hasText(label)).performScrollTo().performTextInput(value)
    }

    @Test fun createsSchedulesAssignsAndOpensRealInspection() {
        field("Lab email", "owner@example.invalid")
        field("Lab password", str("pwA"))
        tap("Sign in to lab")
        waitText("Workspace A · Owner")
        tap("Create service")
        field("Accepted estimate ID", str("estimate"))
        tap("Review change")
        waitText("Accepted estimate #${str("estimate")}")
        tap("Confirm change")
        waitText("Verified on server: #", true)
        val notice = rule.onNodeWithText("Verified on server: #", substring = true).fetchSemanticsNode()
        val text = notice.config[androidx.compose.ui.semantics.SemanticsProperties.Text].single().text
        val job = text.substringAfter('#').substringBefore('.').toLong()
        val client = owner()
        try {
            val conflict = AdminOperation(OperationKind.SCHEDULE, job, start = "2091-01-15T09:00:00-05:00", end = "2091-01-15T10:00:00-05:00")
            assertEquals(OperationOutcome.Denied(409), client.execute(conflict))
            val schedule = conflict.copy(start = "2091-01-16T09:00:00-05:00", end = "2091-01-16T10:00:00-05:00")
            val scheduled = client.execute(schedule)
            assertTrue(scheduled is OperationOutcome.Saved)
            assertEquals(job, (scheduled as OperationOutcome.Saved).id)
            assertTrue(client.execute(AdminOperation(OperationKind.ASSIGN, job, id("crew"))) is OperationOutcome.Saved)
            assertTrue(client.execute(AdminOperation(OperationKind.INSPECT, job, id("property"))) is OperationOutcome.Saved)
            assertEquals(OperationOutcome.Blocked, client.execute(AdminOperation(OperationKind.CREATE, id("estimate"))))
        } finally { assertTrue(client.logout()) }
    }

    @Test fun lostConfirmationAndDuplicateSubmitResolveToOneRealJob() {
        val client = owner()
        val pool = Executors.newFixedThreadPool(2)
        try {
            val op = AdminOperation(OperationKind.CREATE, id("loss"))
            val first = pool.submit<OperationOutcome> { client.execute(op) }
            val second = pool.submit<OperationOutcome> { client.execute(op) }
            val results = listOf(first.get(40, TimeUnit.SECONDS), second.get(40, TimeUnit.SECONDS))
            assertEquals(1, results.count { it is OperationOutcome.Saved && it.recovered })
            assertEquals(1, results.count { it == OperationOutcome.Blocked })
        } finally {
            pool.shutdownNow()
            assertTrue(client.logout())
        }
    }
}
