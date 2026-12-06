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
    private var foreground=true
    @Volatile var view=SessionView(); private set
    private fun aad(s: SessionStore.Session)=("13B|"+s.binding.origin+"|"+s.binding.organizationId+"|"+s.actor.id+"|"+s.actor.role+"|"+s.generation).toByteArray()
    @Synchronized private fun begin(): Long? { if(busy || !foreground) return null; busy=true; view=SessionView(Phase.VERIFYING); return ++generation }
    @Synchronized private fun current(g: Long)=g==generation
    @Synchronized private fun ensureCurrent(g: Long){check(foreground && current(g))}
    @Synchronized fun enterForeground(){foreground=true}
    @Synchronized private fun finish(g: Long, next: SessionView) { if(g==generation){view=next; busy=false} }
    @Synchronized private fun clear(g: Long, phase: Phase) {
        if(g!=generation)return
        store.replace(null); try { marker.clear() } catch(_: Exception) {}
        backgroundAt=null; finish(g,SessionView(phase))
    }
    private fun phase(e: Exception)=if(e is CoreFailure && e.status in listOf(401,403,429)) Phase.DENIED else Phase.UNAVAILABLE
    private fun verifiedContext(g: Long): TenantContext {
        ensureCurrent(g)
        return CoreContracts.context(api.context()).also { ensureCurrent(g);require(AccessPolicy.valid(binding,it)) }
    }
    private fun verifiedActor(g: Long, token: String): Actor {
        ensureCurrent(g);return CoreContracts.actor(api.me(token)).also{ensureCurrent(g)}
    }
    private fun verifiedOverview(g: Long, token: String): Overview {
        ensureCurrent(g);return CoreContracts.overview(api.overview(token)).also{ensureCurrent(g)}
    }
    fun login(email: String,password: String) {
        val g=synchronized(this){if(store.get()!=null)null else begin()}?:return
        var token: String?=null; var candidate: SessionStore.Session?=null
        try {
            verifiedContext(g)
            val start=clock()
            ensureCurrent(g)
            val grant=CoreContracts.login(api.login(email,password)); token=grant.token
            val ctx=verifiedContext(g); val actor=verifiedActor(g,grant.token)
            val deadline=AccessPolicy.deadline(start)
            require(AccessPolicy.live(clock(),start,deadline))
            val s=SessionStore.Session(binding,actor,ctx,grant.token.toCharArray(),start,deadline,g); candidate=s
            val data=if(AccessPolicy.overview(binding,ctx,actor)) verifiedOverview(g,grant.token) else null
            val finalContext=verifiedContext(g); val finalActor=verifiedActor(g,grant.token)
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
        val pair=synchronized(this){val live=store.get()?:return;val next=begin()?:return;live to next}
        val (s,g)=pair
        try {
            require(AccessPolicy.live(clock(),s.started,s.deadline) && marker.verify(aad(s)))
            val token=s.bearer(); val ctx=verifiedContext(g); val actor=verifiedActor(g,token)
            require(ctx==s.context && actor==s.actor)
            val data=if(AccessPolicy.overview(binding,ctx,actor)) verifiedOverview(g,token) else null
            require(verifiedContext(g)==ctx && verifiedActor(g,token)==actor)
            require(AccessPolicy.live(clock(),s.started,s.deadline))
            synchronized(this) { if(current(g)){checked=clock();backgroundAt=null;finish(g,SessionView(Phase.AUTHENTICATED,ctx,actor,data))} }
        } catch(e: Exception) { clear(g,phase(e)) }
    }
    @Synchronized fun networkLost() { ++generation;busy=false;api.cancelPending();clear(generation,Phase.UNAVAILABLE) }
    @Synchronized fun hideForBackground() {
        foreground=false;++generation; busy=false; backgroundAt=clock();api.cancelPending()
        view=SessionView(if(store.get()==null) Phase.SIGNED_OUT else Phase.LOCKED)
    }
    fun resume() {
        val expired=synchronized(this) { if(!foreground||store.get()==null)return;val t=backgroundAt; t!=null && !AccessPolicy.fresh(clock(),t) }
        if(expired) logout() else refresh()
    }
    @Synchronized fun tick(): Boolean {
        val s=store.get()?:return false
        if(!AccessPolicy.live(clock(),s.started,s.deadline)) { ++generation;busy=false;api.cancelPending();clear(generation,Phase.EXPIRED);return false }
        if(view.phase==Phase.AUTHENTICATED && !AccessPolicy.fresh(clock(),checked)) { view=SessionView(Phase.LOCKED);return true }
        return false
    }
    @Synchronized fun detach(): String? {
        ++generation;busy=false;api.cancelPending();val token=store.get()?.bearer()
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
