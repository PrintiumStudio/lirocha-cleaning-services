package com.synmeron.admin.network

import com.synmeron.admin.security.*

/** Strict bounded JSON reader, no coercion, duplicate keys or floating-point integers. */
object StrictJson {
    fun parse(s: String): Any? {
        require(s.length <= 1048576)
        return Reader(s).run { val v = value(0); ws(); require(i == s.length); v }
    }
    private class Reader(val s: String) {
        var i = 0
        fun ws() { while(i < s.length && s[i] in " \t\r\n") i++ }
        private fun take(c: Char): Boolean { ws(); if(i < s.length && s[i] == c) { i++; return true }; return false }
        private fun need(c: Char) { require(take(c)) }
        fun value(depth: Int): Any? {
            require(depth <= 16); ws(); require(i < s.length)
            return when(s[i]) {
                '{' -> { i++; val m = linkedMapOf<String,Any?>(); if(!take('}')) {
                    do { val k = string(); require(!m.containsKey(k)); need(':'); m[k]=value(depth+1); require(m.size<=512) } while(take(','))
                    need('}')
                }; m }
                '[' -> { i++; val a = arrayListOf<Any?>(); if(!take(']')) {
                    do { a.add(value(depth+1)); require(a.size<=512) } while(take(',')); need(']')
                }; a }
                '"' -> string()
                't' -> literal("true",true)
                'f' -> literal("false",false)
                'n' -> literal("null",null)
                else -> { val start=i; if(s[i]=='-') i++; require(i<s.length && s[i] in '0'..'9')
                    if(s[i]=='0') i++ else while(i<s.length && s[i] in '0'..'9') i++
                    s.substring(start,i).toLong() }
            }
        }
        private fun literal(t: String, v: Any?): Any? { require(s.startsWith(t,i)); i+=t.length; return v }
        private fun string(): String {
            need('"'); val b=StringBuilder()
            while(i<s.length) {
                val c=s[i++]; if(c=='"') return b.toString()
                require(c.code>=32)
                if(c=='\\') {
                    require(i<s.length)
                    b.append(when(val e=s[i++]) {
                        '"','\\','/' -> e
                        'b' -> '\b'; 'f' -> '\u000c'; 'n' -> '\n'; 'r' -> '\r'; 't' -> '\t'
                        'u' -> { require(i+4<=s.length); val v=s.substring(i,i+4).toInt(16).toChar(); i+=4; v }
                        else -> error("Invalid escape")
                    })
                } else b.append(c)
                require(b.length<=16384)
            }
            error("Unterminated string")
        }
    }
    fun quote(s: String): String = buildString {
        append('"'); s.forEach { c -> when(c) { '"' -> append("\\\""); '\\' -> append("\\\\"); else -> if(c.code<32) append("\\u"+c.code.toString(16).padStart(4,'0')) else append(c) } }; append('"')
    }
}
class LoginGrant(val token: String, val ttl: Long) { override fun toString()="LoginGrant(redacted)" }
data class Overview(val clients: Long, val leads: Long, val estimates: Long, val jobs: Long, val upcoming: Long)
object CoreContracts {
    val modules = setOf("crm","home-dna","quote","booking","logistics","coverage","tracking","customer-portal","professional-portal","quality","finance","governance","inventory","academy","airbnb","enterprise","automation","smart-ai")
    private fun obj(v: Any?, vararg keys: String): Map<*,*> {
        require(v is Map<*,*> && v.keys == keys.toSet()); return v
    }
    private fun text(v: Any?, pattern: String): String { require(v is String && v.matches(Regex(pattern))); return v }
    private fun n(v: Any?, min: Long=0, max: Long=9007199254740991L): Long { require(v is Long && v in min..max); return v }
    fun context(s: String): TenantContext {
        val r=obj(StrictJson.parse(s),"organization_id","slug","segment","active","effective_modules","branding","plan_id","seats","commercial_billing_enabled")
        val id=text(r["organization_id"],"[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}")
        text(r["slug"],"[a-z][a-z0-9-]{2,39}")
        val segment=text(r["segment"],"cleaning|painting|construction|framing|epoxy|landscape")
        val active=r["active"] as? Boolean ?: error("Invalid active")
        require(r["commercial_billing_enabled"]==false)
        val raw=r["effective_modules"] as? List<*> ?: error("Invalid modules")
        val mods=raw.map { require(it is String && it in modules); it }.toSet()
        require(mods.size==raw.size && mods.size<=18)
        val plan=r["plan_id"]?.let { text(it,"[a-z][a-z0-9-]{2,39}") }
        val seats=r["seats"]?.let { n(it,1,250) }
        require((plan==null)==(seats==null) && (!active || (segment=="cleaning" && plan!=null)) && (active || mods.isEmpty()))
        val b=obj(r["branding"],"version","name","tagline","primary","accent","monogram")
        n(b["version"]); val name=text(b["name"],"[A-Za-z0-9 .,&!()_-]{2,80}")
        text(b["tagline"],"[A-Za-z0-9 .,&!()_-]{0,100}")
        text(b["primary"],"#[a-fA-F0-9]{6}"); text(b["accent"],"#[a-fA-F0-9]{6}"); text(b["monogram"],"[A-Z0-9]{1,4}")
        return TenantContext(id,active,mods,name,plan,seats)
    }
    fun login(s: String): LoginGrant {
        val r=obj(StrictJson.parse(s),"token","expires_in")
        return LoginGrant(text(r["token"],"[a-f0-9]{64}"),n(r["expires_in"],3600,3600))
    }
    fun actor(s: String): Actor {
        val r=obj(StrictJson.parse(s),"id","role")
        return Actor(n(r["id"],1),Role.valueOf(text(r["role"],"owner|staff|viewer")))
    }
    private fun counts(v: Any?, keys: Set<String>): Long {
        if(v is List<*> && v.isEmpty()) return 0
        require(v is Map<*,*> && v.keys.all { it in keys })
        var total=0L
        v.values.forEach { total=Math.addExact(total,n(it)); require(total<=9007199254740991L) }
        return total
    }
    fun overview(s: String): Overview {
        val r=obj(StrictJson.parse(s),"leads","clients","estimates","jobs","upcoming")
        return Overview(n(r["clients"]),counts(r["leads"],setOf("new","contacted","converted","closed")),
            counts(r["estimates"],setOf("draft","requested","accepted","declined","expired")),
            counts(r["jobs"],setOf("pending","scheduled","active","completed","cancelled")),n(r["upcoming"]))
    }
    fun logout(s: String): Boolean = obj(StrictJson.parse(s),"success")["success"]==true
    fun credentials(email: String, password: String): String {
        require(email.toByteArray().size in 1..254 && email.matches(Regex("[^\\s@]+@[^\\s@]+")) && password.toByteArray().size in 1..72 && '\u0000' !in password)
        return "{\"email\":"+StrictJson.quote(email.trim())+",\"password\":"+StrictJson.quote(password)+"}"
    }
}
