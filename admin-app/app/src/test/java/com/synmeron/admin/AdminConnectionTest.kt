package com.synmeron.admin

import org.junit.Assert.*
import org.junit.Test

class AdminConnectionTest {
    private val tenant = "123456ab-1234-4a12-8912-123456789abc"
    private val other = "123456ab-1234-4a12-8912-123456789abd"

    @Test fun identityAndModuleAreBothRequired() {
        assertTrue(matchesTenant(tenant, tenant, true, listOf("crm")))
        assertFalse(matchesTenant(tenant, other, true, listOf("crm")))
        assertFalse(matchesTenant(tenant, tenant, false, listOf("crm")))
        assertFalse(matchesTenant(tenant, tenant, true, listOf("quality")))
        assertFalse(matchesTenant("fake", "fake", true, listOf("crm")))
    }
    @Test fun localDatesRequireAnExplicitOffset() {
        assertTrue(isLocalScheduleTime("2090-11-05T01:30:00-04:00"))
        assertTrue(isLocalScheduleTime("2090-11-05T01:30:00-05:00"))
        assertFalse(isLocalScheduleTime("2090-11-05T01:30:00"))
    }
    @Test fun transportNeverDeclaresBusinessWrites() {
        assertEquals(setOf("auth/login", "auth/logout"), ReadRoute.entries.filter { it.post }.map { it.path }.toSet())
    }
    @Test fun defaultOrReleaseBuildHasNoConnectedLabEndpoint() {
        // Proof is meaningful on the separate unconfigured debug and release invocations.
        assertTrue(LabConnection.endpoints.isEmpty())
    }
}
