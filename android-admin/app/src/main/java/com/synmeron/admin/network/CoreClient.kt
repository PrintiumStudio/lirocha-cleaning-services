package com.synmeron.admin.network

import com.synmeron.admin.security.TenantBinding
import java.net.URL
import java.net.Proxy
import java.io.ByteArrayOutputStream
import java.nio.ByteBuffer
import java.nio.charset.CodingErrorAction
import javax.net.ssl.HttpsURLConnection

class CoreFailure(val status: Int) : Exception("Core request rejected")
interface CoreApi {
    fun context(): String
    fun login(email: String,password: String): String
    fun me(token: String): String
    fun overview(token: String): String
    fun logout(token: String): String
}
class CoreClient(private val binding: TenantBinding) : CoreApi {
    override fun context()=request(Endpoint.CONTEXT)
    override fun login(email: String,password: String)=request(Endpoint.LOGIN, body=CoreContracts.credentials(email,password))
    override fun me(token: String)=request(Endpoint.ME,token)
    override fun overview(token: String)=request(Endpoint.OVERVIEW,token)
    override fun logout(token: String)=request(Endpoint.LOGOUT,token,"{}")
    private fun request(endpoint: Endpoint, token: String?=null, body: String?=null): String {
        require(endpoint.authenticated == (token != null))
        require(token==null || token.matches(Regex("[a-f0-9]{64}")))
        val bytes=body?.toByteArray(Charsets.UTF_8)
        require(bytes==null || bytes.size<=16384)
        val c=URL(binding.origin+endpoint.path).openConnection(Proxy.NO_PROXY) as HttpsURLConnection
        val started=System.nanoTime()
        fun withinDeadline(){require(System.nanoTime()-started <= 15_000_000_000L)}
        try {
            c.instanceFollowRedirects=false; c.useCaches=false; c.connectTimeout=5000; c.readTimeout=10000
            c.requestMethod=endpoint.method
            c.setRequestProperty("Accept","application/json"); c.setRequestProperty("Accept-Encoding","identity")
            c.setRequestProperty("Cache-Control","no-store")
            c.setRequestProperty("Origin",binding.origin)
            if(token!=null) c.setRequestProperty("Authorization","Bearer "+token)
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
        } finally { bytes?.fill(0); c.disconnect() }
    }
}
