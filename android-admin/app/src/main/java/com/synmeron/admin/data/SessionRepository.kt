package com.synmeron.admin.data

import com.synmeron.admin.network.*
import com.synmeron.admin.security.*

enum class Phase { SIGNED_OUT, VERIFYING, AUTHENTICATED, DENIED, UNAVAILABLE, EXPIRED, LOCKED }
data class SessionView(val phase: Phase=Phase.SIGNED_OUT, val tenant: TenantContext?=null,
                       val actor: Actor?=null, val overview: Overview?=null, val logoutUncertain: Boolean=false)
class SessionRepository(private val binding: TenantBinding, private val api: CoreApi, private val marker: SessionMarker, private val clock: ()->Long) {
    private val store=SessionStore()
    private var generation=0L
    private var busy=false
    private var checked=0L
    private var backgroundAt: Long?=null
    @Volatile var view=SessionView(); private set
    private fun aad(s: SessionStore.Session)=("13B|"+s.binding.origin+"|"+s.binding.organizationId+"|"+s.actor.id+"|"+s.actor.role+"|"+s.generation).toByteArray()
    @Synchronized private fun begin(): Long? { if(busy) return null; busy=true; view=SessionView(Phase.VERIFYING); return ++generation }
    @Synchronized private fun current(g: Long)=g==generation
    @Synchronized private fun finish(g: Long, next: SessionView) { if(g==generation){view=next; busy=false} }
    @Synchronized private fun clear(g: Long, phase: Phase) {
        if(g!=generation)return
        store.replace(null); try { marker.clear() } catch(_: Exception) {}
        backgroundAt=null; finish(g,SessionView(phase))
    }
    private fun phase(e: Exception)=if(e is CoreFailure && e.status in listOf(401,403,429)) Phase.DENIED else Phase.UNAVAILABLE
    private fun verifiedContext(): TenantContext = CoreContracts.context(api.context()).also { require(AccessPolicy.valid(binding,it)) }
    fun login(email: String,password: String) {
        val g=begin()?:return; var token: String?=null; var candidate: SessionStore.Session?=null
        try {
            verifiedContext()
            val start=clock()
            val grant=CoreContracts.login(api.login(email,password)); token=grant.token
            val ctx=verifiedContext(); val actor=CoreContracts.actor(api.me(grant.token))
            val deadline=AccessPolicy.deadline(start)
            require(AccessPolicy.live(clock(),start,deadline))
            val s=SessionStore.Session(binding,actor,ctx,grant.token.toCharArray(),start,deadline,g); candidate=s
            val data=if(AccessPolicy.overview(binding,ctx,actor)) CoreContracts.overview(api.overview(grant.token)) else null
            val finalContext=verifiedContext(); val finalActor=CoreContracts.actor(api.me(grant.token))
            require(finalContext==ctx && finalActor==actor && AccessPolicy.live(clock(),start,deadline))
            synchronized(this) {
                if(current(g)) {
                    marker.create(aad(s)); store.replace(s); checked=clock(); backgroundAt=null
                    finish(g,SessionView(Phase.AUTHENTICATED,ctx,actor,data)); token=null; candidate=null
                } else s.erase()
            }
        } catch(e: Exception) { clear(g,phase(e)) }
        finally { candidate?.erase();token?.let { try { api.logout(it) } catch(_: Exception) {} } }
    }
    fun refresh() {
        val s=store.get()?:return
        val g=begin()?:return
        try {
            require(AccessPolicy.live(clock(),s.started,s.deadline) && marker.verify(aad(s)))
            val token=s.bearer(); val ctx=verifiedContext(); val actor=CoreContracts.actor(api.me(token))
            require(ctx==s.context && actor==s.actor)
            val data=if(AccessPolicy.overview(binding,ctx,actor)) CoreContracts.overview(api.overview(token)) else null
            require(verifiedContext()==ctx && CoreContracts.actor(api.me(token))==actor)
            require(AccessPolicy.live(clock(),s.started,s.deadline))
            synchronized(this) { if(current(g)){checked=clock();backgroundAt=null;finish(g,SessionView(Phase.AUTHENTICATED,ctx,actor,data))} }
        } catch(e: Exception) { clear(g,phase(e)) }
    }
    @Synchronized fun networkLost() { ++generation;busy=false;clear(generation,Phase.UNAVAILABLE) }
    @Synchronized fun hideForBackground() {
        ++generation; busy=false; backgroundAt=clock()
        view=SessionView(if(store.get()==null) Phase.SIGNED_OUT else Phase.LOCKED)
    }
    fun resume() {
        val s=store.get()?:return
        val expired=synchronized(this) { val t=backgroundAt; t!=null && !AccessPolicy.fresh(clock(),t) }
        if(expired) logout() else refresh()
    }
    @Synchronized fun tick(): Boolean {
        val s=store.get()?:return false
        if(!AccessPolicy.live(clock(),s.started,s.deadline)) { ++generation;busy=false;clear(generation,Phase.EXPIRED);return false }
        if(view.phase==Phase.AUTHENTICATED && !AccessPolicy.fresh(clock(),checked)) { view=SessionView(Phase.LOCKED);return true }
        return false
    }
    @Synchronized fun detach(): String? {
        ++generation;busy=false;val token=store.get()?.bearer()
        clear(generation,Phase.SIGNED_OUT);return token
    }
    fun revoke(token: String?) {
        if(token==null)return
        val g=synchronized(this){generation}
        val success=try { CoreContracts.logout(api.logout(token)) } catch(_:Exception){false}
        synchronized(this){if(g==generation && view.phase==Phase.SIGNED_OUT) view=SessionView(logoutUncertain=!success)}
    }
    fun logout()=revoke(detach())
}
