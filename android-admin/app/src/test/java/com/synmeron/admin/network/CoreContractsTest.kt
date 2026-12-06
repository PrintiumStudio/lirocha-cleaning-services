package com.synmeron.admin.network
import com.synmeron.admin.security.TenantBinding
import org.junit.Assert.*
import org.junit.Test
class CoreContractsTest {
    private val id="aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa"
    private fun reject(block:()->Any?) { try{block()}catch(_:Exception){return};fail("Invalid contract accepted") }
    @Test fun rejectHttp(){reject { TenantBinding("http://example.invalid",id) }}
    @Test fun rejectUserInfo(){reject { TenantBinding("https://x@example.invalid",id) }}
    @Test fun rejectPath(){reject { TenantBinding("https://example.invalid/api",id) }}
    @Test fun rejectQuery(){reject { TenantBinding("https://example.invalid?x=1",id) }}
    @Test fun rejectBadUuid(){reject { TenantBinding("https://example.invalid","bad") }}
    @Test fun routeAllowlist(){assertNull(Endpoint.find("POST","/api/v1/admin/overview"));assertNull(Endpoint.find("GET","/api/v1/leads"));assertEquals(5,Endpoint.entries.size)}
    @Test fun tokenShape(){reject { CoreContracts.login("{\"token\":\"bad\",\"expires_in\":3600}") }}
    @Test fun ttl(){reject { CoreContracts.login("{\"token\":\""+ "a".repeat(64)+"\",\"expires_in\":7200}") }}
    @Test fun unknownRole(){reject { CoreContracts.actor("{\"id\":1,\"role\":\"admin\"}") }}
    @Test fun badActor(){reject { CoreContracts.actor("{\"id\":0,\"role\":\"owner\"}") }}
    @Test fun duplicateJson(){reject { StrictJson.parse("{\"id\":1,\"id\":2}") }}
    @Test fun trailingJson(){reject { StrictJson.parse("{} garbage") }}
    @Test fun integerOnly(){reject { StrictJson.parse("1.5") }}
    @Test fun sizeLimit(){reject { StrictJson.parse(" ".repeat(1048577)) }}
    @Test fun passwordLimit(){reject { CoreContracts.credentials("owner@example.invalid","a".repeat(73)) }}
}
