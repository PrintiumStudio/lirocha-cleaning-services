package com.synmeron.admin.security
import org.junit.Assert.*
import org.junit.Test
class AccessPolicyTest {
    private val id="aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa"
    private val other="bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb"
    private val b=TenantBinding("https://example.invalid",id)
    private val c=TenantContext(id,true,setOf("crm"),"Synthetic", "starter",5)
    @Test fun validBinding(){assertTrue(AccessPolicy.valid(b,c))}
    @Test fun wrongTenant(){assertFalse(AccessPolicy.valid(b,c.copy(id=other)))}
    @Test fun inactive(){assertFalse(AccessPolicy.valid(b,c.copy(active=false)))}
    @Test fun owner(){assertTrue(AccessPolicy.overview(b,c,Actor(1,Role.owner)))}
    @Test fun staff(){assertTrue(AccessPolicy.overview(b,c,Actor(1,Role.staff)))}
    @Test fun viewer(){assertTrue(AccessPolicy.overview(b,c,Actor(1,Role.viewer)))}
    @Test fun noCrm(){assertFalse(AccessPolicy.overview(b,c.copy(modules=emptySet()),Actor(1,Role.owner)))}
    @Test fun noWrites(){assertFalse(AccessPolicy.write())}
    @Test fun deadline(){assertEquals(3571000L,AccessPolicy.deadline(1000))}
    @Test fun expired(){assertFalse(AccessPolicy.live(3571000,1000,3571000))}
    @Test fun clockRollback(){assertFalse(AccessPolicy.live(999,1000,3571000))}
    @Test fun freshness(){assertFalse(AccessPolicy.fresh(61000,1000))}
    @Test fun roleDrift(){assertFalse(AccessPolicy.same(Actor(1,Role.owner),Actor(1,Role.viewer)))}
    @Test fun actorDrift(){assertFalse(AccessPolicy.same(Actor(1,Role.staff),Actor(2,Role.staff)))}
    @Test fun secretErasure(){val s=SessionStore();val x=SessionStore.Session(b,Actor(1,Role.owner),c,"a".repeat(64).toCharArray(),0,1,1);s.replace(x);s.replace(null);assertNull(s.get());assertTrue(x.bearer().all{it.code==0})}
}
