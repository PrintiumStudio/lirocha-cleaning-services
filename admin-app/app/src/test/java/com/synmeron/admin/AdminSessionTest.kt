package com.synmeron.admin

import org.junit.Assert.*
import org.junit.Assume.assumeTrue
import org.junit.Test
import java.util.concurrent.CountDownLatch
import java.util.concurrent.Executors
import java.util.concurrent.TimeUnit

class AdminSessionTest {
    @Test fun availabilityMatchesBuildTypeAndReleaseRejectsEveryDemoRole() {
        assertEquals(BuildConfig.DEBUG, LabAccess.available)
        val s = AdminSession()
        if (!BuildConfig.DEBUG) {
            Role.entries.forEach { role ->
                listOf("A", "B", "invalid").forEach { workspace -> assertFalse(s.signIn(workspace, role)) }
            }
            assertNull(s.snapshot())
            assertNull(LabAccess.workspace("A"))
            assertNull(LabAccess.workspace("B"))
        } else {
            assertFalse(s.signIn("invalid", Role.OWNER))
            assertTrue(s.signIn("A", Role.OWNER))
        }
    }

    private fun session(role: Role = Role.OWNER): AdminSession {
        assumeTrue(BuildConfig.DEBUG)
        return AdminSession().apply { assertTrue(signIn("A", role)) }
    }

    @Test fun ownerCompletesFlowInOrder() {
        val s = session()
        assertEquals(Outcome.SAVED, s.createService("A-101"))
        assertEquals(Outcome.INVALID_STATE, s.assign("A-101", "A-C1"))
        assertEquals(Outcome.INVALID_STATE, s.inspect("A-101"))
        assertEquals(Outcome.SAVED, s.schedule("A-101", Slot.MORNING))
        assertEquals(Outcome.SAVED, s.assign("A-101", "A-C1"))
        assertEquals(Outcome.SAVED, s.inspect("A-101"))
        assertEquals(Outcome.INVALID_STATE, s.inspect("A-101"))
        assertTrue(s.snapshot()!!.jobs.single().inspected)
    }

    @Test fun staffCanDispatchButCannotInspect() {
        val s = session(Role.STAFF)
        assertEquals(Outcome.SAVED, s.createService("A-101"))
        assertEquals(Outcome.SAVED, s.schedule("A-101", Slot.MORNING))
        assertEquals(Outcome.SAVED, s.assign("A-101", "A-C1"))
        assertEquals(Outcome.DENIED, s.inspect("A-101"))
        assertFalse(s.snapshot()!!.jobs.single().inspected)
    }

    @Test fun viewerCannotMutateAnyStep() {
        val s = session(Role.VIEWER)
        assertEquals(2, s.snapshot()!!.workspace.estimates.size)
        assertEquals(Outcome.DENIED, s.createService("A-101"))
        assertEquals(Outcome.DENIED, s.schedule("A-101", Slot.MORNING))
        assertEquals(Outcome.DENIED, s.assign("A-101", "A-C1"))
        assertEquals(Outcome.DENIED, s.inspect("A-101"))
        assertTrue(s.snapshot()!!.jobs.isEmpty())
    }

    @Test fun foreignWorkspaceAndCrewIdsRejectedAndSignOutClearsState() {
        val s = session()
        assertFalse(s.signIn("B", Role.OWNER))
        assertEquals(Outcome.NOT_FOUND, s.createService("B-201"))
        assertEquals(Outcome.SAVED, s.createService("A-101"))
        assertEquals(Outcome.SAVED, s.schedule("A-101", Slot.MORNING))
        assertEquals(Outcome.NOT_FOUND, s.assign("A-101", "B-C1"))
        s.signOut()
        assertNull(s.snapshot())
        assertEquals(Outcome.SIGNED_OUT, s.inspect("A-101"))
        assertTrue(s.signIn("B", Role.OWNER))
        assertTrue(s.snapshot()!!.jobs.isEmpty())
        assertEquals(Outcome.NOT_FOUND, s.createService("A-101"))
        assertEquals(setOf("B-201", "B-202"), s.snapshot()!!.workspace.estimates.map { it.id }.toSet())
    }

    @Test fun occupiedSlotRejectedWithoutChangingSecondJob() {
        val s = session()
        assertEquals(Outcome.SAVED, s.createService("A-101"))
        assertEquals(Outcome.SAVED, s.createService("A-102"))
        assertEquals(Outcome.SAVED, s.schedule("A-101", Slot.MORNING))
        assertEquals(Outcome.CONFLICT, s.schedule("A-102", Slot.MORNING))
        assertNull(s.snapshot()!!.jobs.single { it.estimateId == "A-102" }.slot)
        assertEquals(Outcome.SAVED, s.schedule("A-102", Slot.MIDDAY))
    }

    @Test fun simultaneousDuplicateCreatesOnlyOneService() {
        val s = session()
        val start = CountDownLatch(1)
        val pool = Executors.newFixedThreadPool(2)
        try {
            val requests = List(2) { pool.submit<Outcome> {
                check(start.await(5, TimeUnit.SECONDS))
                s.createService("A-101")
            } }
            start.countDown()
            assertEquals(setOf(Outcome.SAVED, Outcome.DUPLICATE),
                requests.map { it.get(5, TimeUnit.SECONDS) }.toSet())
            assertEquals(1, s.snapshot()!!.jobs.size)
        } finally { pool.shutdownNow() }
    }
}
