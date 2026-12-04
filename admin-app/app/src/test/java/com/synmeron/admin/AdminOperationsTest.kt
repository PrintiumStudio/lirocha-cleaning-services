package com.synmeron.admin

import org.junit.Assert.*
import org.junit.Test

class AdminOperationsTest {
    @Test fun exactRoleBoundariesAndNoUnapprovedKinds() {
        val kinds = OperationKind.entries
        assertEquals(4, kinds.size)
        assertTrue(kinds.none { Role.VIEWER in it.roles })
        assertEquals(setOf(Role.OWNER), OperationKind.INSPECT.roles)
        assertTrue(kinds.filterNot { it == OperationKind.INSPECT }.all { Role.STAFF in it.roles })
    }

    @Test fun easternTimeRejectsWrongOffsetReverseOrSpringGap() {
        val a = "2027-11-07T01:25:00-04:00"
        val b = "2027-11-07T01:30:00-05:00"
        assertEquals(a to b, easternInterval(a, b))
        assertTrue(runCatching { easternInterval(b, a) }.isFailure)
        assertTrue(runCatching { easternInterval("2027-03-14T02:30:00-05:00", "2027-03-14T04:30:00-04:00") }.isFailure)
        assertTrue(runCatching { easternInterval("2091-01-15T09:00:00Z", "2091-01-15T10:00:00Z") }.isFailure)
    }

    @Test fun definiteRejectionCanBeRevisedButUnknownHoldsTenant() {
        val ledger = OperationLedger()
        val op = AdminOperation(OperationKind.CREATE, 100)
        assertTrue(ledger.begin("A", op))
        assertFalse(ledger.begin("A", op))
        ledger.rejected("A", op)
        assertTrue(ledger.begin("A", op))
        ledger.hold("A")
        assertFalse(ledger.begin("A", AdminOperation(OperationKind.CREATE, 101)))
        assertTrue(ledger.begin("B", op))
    }

    @Test fun constructedCommandsCannotTargetArbitraryRoutes() {
        assertEquals("admin/jobs", AdminOperation(OperationKind.CREATE, 1).path)
        assertEquals("admin/governance/assignments", AdminOperation(OperationKind.ASSIGN, 10, 11).path)
        assertTrue(runCatching { AdminOperation(OperationKind.INSPECT, 1) }.isFailure)
        assertTrue(runCatching { AdminOperation(OperationKind.ASSIGN, -1, 2) }.isFailure)
    }
}
