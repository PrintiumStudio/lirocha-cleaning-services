package com.synmeron.admin.network

import com.synmeron.admin.security.TenantBinding
import java.net.URL
import java.net.Proxy
import java.io.ByteArrayOutputStream
import java.nio.ByteBuffer
import java.nio.charset.CodingErrorAction
import javax.net.ssl.HttpsURLConnection
import java.io.IOException
import java.util.concurrent.*
import java.util.concurrent.atomic.AtomicBoolean
import java.util.concurrent.atomic.AtomicReference

class CoreFailure(val status: Int) : Exception("Core request rejected")
interface CoreApi {
    fun context(): String
    fun login(email: String,password: String): String
    fun me(token: String): String
    fun overview(token: String): String
    fun logout(token: String): String
    fun cancelPending() {}
}
class CoreTimeout : IOException("Core request deadline exceeded")
class CoreClient(private val binding: TenantBinding) : CoreApi {
    companion object {
        private fun pool(size: Int)=ThreadPoolExecutor(size,size,30L,TimeUnit.SECONDS,
            ArrayBlockingQueue<Runnable>(8),ThreadFactory { job -> Thread(job,"synmeron-core-io").apply{isDaemon=true} },
            ThreadPoolExecutor.AbortPolicy()).apply{allowCoreThreadTimeOut(true)}
        private val io=pool(4)
        private val closeIo=pool(2)
    }
    private class Call {
        val cancelled=AtomicBoolean(false)
        val connection=AtomicReference<HttpsURLConnection?>(null)
        lateinit var task: FutureTask<String>
        fun stop(){
            cancelled.set(true);task.cancel(true)
            val c=connection.get()
            if(c!=null) try{closeIo.execute{c.disconnect()}}catch(_:RejectedExecutionException){}
        }
        fun requireLive(){if(cancelled.get()||Thread.currentThread().isInterrupted)throw CancellationException("Core request cancelled")}
    }
    private val pending=ConcurrentHashMap.newKeySet<Call>()
    override fun cancelPending(){pending.toList().forEach{it.stop()}}
    override fun context()=request(Endpoint.CONTEXT)
    override fun login(email: String,password: String)=request(Endpoint.LOGIN, body=CoreContracts.credentials(email,password))
    override fun me(token: String)=request(Endpoint.ME,token)
    override fun overview(token: String)=request(Endpoint.OVERVIEW,token)
    override fun logout(token: String)=request(Endpoint.LOGOUT,token,"{}")
    private fun request(endpoint: Endpoint, token: String?=null, body: String?=null): String {
        val call=Call()
        call.task=FutureTask<String>{perform(call,endpoint,token,body)}
        pending.add(call)
        try{
            io.execute(call.task)
            return call.task.get(15,TimeUnit.SECONDS)
        }catch(_:TimeoutException){call.stop();throw CoreTimeout()}
        catch(e:InterruptedException){call.stop();Thread.currentThread().interrupt();throw IOException("Core request interrupted",e)}
        catch(e:ExecutionException){throw (e.cause as? Exception ?: IOException("Core request failed"))}
        finally{pending.remove(call)}
    }
    private fun perform(call: Call, endpoint: Endpoint, token: String?, body: String?): String {
        call.requireLive()
        require(endpoint.authenticated == (token != null))
        require(token==null || token.matches(Regex("[a-f0-9]{64}")))
        val bytes=body?.toByteArray(Charsets.UTF_8)
        require(bytes==null || bytes.size<=16384)
        val c=URL(binding.origin+endpoint.path).openConnection(Proxy.NO_PROXY) as HttpsURLConnection
        call.connection.set(c)
        val started=System.nanoTime()
        fun withinDeadline(){call.requireLive();if(System.nanoTime()-started>15_000_000_000L)throw CoreTimeout()}
        try {
            withinDeadline()
            c.instanceFollowRedirects=false; c.useCaches=false; c.connectTimeout=5000; c.readTimeout=10000
            c.requestMethod=endpoint.method
            c.setRequestProperty("Accept","application/json"); c.setRequestProperty("Accept-Encoding","identity")
            c.setRequestProperty("Cache-Control","no-store")
            c.setRequestProperty("Origin",binding.origin)
            if(token!=null) c.setRequestProperty("Authorization","Bearer "+token)
            withinDeadline()
            if(bytes!=null) { c.doOutput=true; c.setRequestProperty("Content-Type","application/json"); c.setFixedLengthStreamingMode(bytes.size); c.outputStream.use { it.write(bytes) } }
            val status=c.responseCode
            withinDeadline()
            if(status!=200) throw CoreFailure(status)
            require(c.contentType?.substringBefore(';')?.trim()?.lowercase()=="application/json")
            require(c.contentEncoding==null || c.contentEncoding.equals("identity",true))
            require(c.contentLengthLong<=1048576)
            require(c.getHeaderField("Cache-Control")?.split(',')?.any{it.trim().equals("no-store",true)}==true)
            val output=ByteArrayOutputStream()
            val buf=ByteArray(8192)
            c.inputStream.use { input -> while(true) { val n=input.read(buf); withinDeadline(); if(n<0) break; require(output.size()+n<=1048576); output.write(buf,0,n) } }
            return Charsets.UTF_8.newDecoder().onMalformedInput(CodingErrorAction.REPORT).onUnmappableCharacter(CodingErrorAction.REPORT).decode(ByteBuffer.wrap(output.toByteArray())).toString()
        } finally { bytes?.fill(0); call.connection.set(null); c.disconnect() }
    }
}
