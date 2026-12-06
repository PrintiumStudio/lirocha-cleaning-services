package com.synmeron.admin.security
import org.junit.Assert.*
import org.junit.Test
import com.synmeron.admin.data.*
import com.synmeron.admin.network.*
import java.util.concurrent.*
import java.util.concurrent.atomic.AtomicInteger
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

    private class FakeApi : CoreApi {
        val entered=CountDownLatch(1)
        val release=CountDownLatch(1)
        val grants=AtomicInteger()
        val revocations=AtomicInteger()
        @Volatile var blockAt=""
        private fun pause(stage:String){if(blockAt==stage){entered.countDown();check(release.await(5,TimeUnit.SECONDS))}}
        override fun context():String {pause("context");return """{"organization_id":"aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa","slug":"synthetic","segment":"cleaning","active":true,"effective_modules":["crm"],"branding":{"version":1,"name":"Synthetic","tagline":"","primary":"#000000","accent":"#ffffff","monogram":"S"},"plan_id":"starter","seats":5,"commercial_billing_enabled":false}"""}
        override fun login(email:String,password:String):String{grants.incrementAndGet();pause("login");return """{"token":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","expires_in":3600}"""}
        override fun me(token:String):String{pause("me");return """{"id":1,"role":"owner"}"""}
        override fun overview(token:String):String{pause("overview");return """{"clients":1,"leads":[],"estimates":[],"jobs":[],"upcoming":0}"""}
        override fun logout(token:String):String{revocations.incrementAndGet();return """{"success":true}"""}
    }
    private class Marker:SessionMarker{
        private var value:ByteArray?=null
        override fun create(aad:ByteArray){value=aad.copyOf()}
        override fun verify(aad:ByteArray)=value?.contentEquals(aad)==true
        override fun clear(){value=null}
    }
    private fun concurrent(api:FakeApi, action:()->Unit, whileBlocked:()->Unit){
        val pool=Executors.newSingleThreadExecutor()
        val f=pool.submit{action()}
        try{assertTrue(api.entered.await(5,TimeUnit.SECONDS));whileBlocked();api.release.countDown();f.get(5,TimeUnit.SECONDS)}
        finally{api.release.countDown();pool.shutdownNow()}
    }
    private fun authenticate(r:SessionRepository){r.login("owner@example.invalid","synthetic");assertEquals(Phase.AUTHENTICATED,r.view.phase)}
    @Test fun lateLoginGrantCannotRestoreAfterLogout(){
        val api=FakeApi();val r=SessionRepository(b,api,Marker()){1000}
        api.blockAt="login"
        concurrent(api,{r.login("owner@example.invalid","synthetic")},{r.logout()})
        assertEquals(Phase.SIGNED_OUT,r.view.phase);assertNull(r.view.overview);assertEquals(1,api.revocations.get())
    }
    @Test fun backgroundCancelsUnissuedGrant(){
        val api=FakeApi();val r=SessionRepository(b,api,Marker()){1000};api.blockAt="context"
        concurrent(api,{r.login("owner@example.invalid","synthetic")},{r.hideForBackground()})
        assertEquals(0,api.grants.get());assertNull(r.view.overview)
        r.login("owner@example.invalid","synthetic");assertEquals(0,api.grants.get())
    }
    @Test fun lateOverviewAfterLogoutCannotPublish(){
        val api=FakeApi();val r=SessionRepository(b,api,Marker()){1000};authenticate(r);api.blockAt="overview"
        concurrent(api,{r.refresh()},{r.logout()})
        assertEquals(Phase.SIGNED_OUT,r.view.phase);assertNull(r.view.overview)
    }
    @Test fun backgroundRefreshCannotPublishAndResumeRevalidates(){
        val api=FakeApi();val r=SessionRepository(b,api,Marker()){1000};authenticate(r);api.blockAt="overview"
        concurrent(api,{r.refresh()},{r.hideForBackground()})
        assertEquals(Phase.LOCKED,r.view.phase);assertNull(r.view.overview)
        api.blockAt="";r.enterForeground();r.resume();assertEquals(Phase.AUTHENTICATED,r.view.phase)
    }
    @Test fun expiryClearsRepositoryState(){
        val api=FakeApi();var now=1000L;val r=SessionRepository(b,api,Marker()){now};authenticate(r)
        now=3571000L;assertFalse(r.tick());assertEquals(Phase.EXPIRED,r.view.phase);assertNull(r.view.overview);r.refresh();assertEquals(Phase.EXPIRED,r.view.phase)
    }
    @Test fun duplicateLoginDoesNotIssueSecondGrant(){
        val api=FakeApi();val r=SessionRepository(b,api,Marker()){1000};api.blockAt="login"
        concurrent(api,{r.login("owner@example.invalid","synthetic")},{r.login("owner@example.invalid","synthetic")})
        assertEquals(1,api.grants.get());assertEquals(Phase.AUTHENTICATED,r.view.phase);r.logout()
    }
    @Test fun networkLossInvalidatesInFlightRead(){
        val api=FakeApi();val r=SessionRepository(b,api,Marker()){1000};authenticate(r);api.blockAt="overview"
        concurrent(api,{r.refresh()},{r.networkLost()})
        assertEquals(Phase.UNAVAILABLE,r.view.phase);assertNull(r.view.overview)
    }
}
