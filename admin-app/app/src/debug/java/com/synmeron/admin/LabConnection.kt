package com.synmeron.admin

import java.io.ByteArrayInputStream
import java.security.KeyStore
import java.security.cert.CertificateFactory
import java.util.Base64
import javax.net.ssl.SSLContext
import javax.net.ssl.TrustManagerFactory

internal object LabConnection {
    val endpoints: List<LabEndpoint> by lazy {
        if (BuildConfig.LAB_CA.isEmpty()) return@lazy emptyList()
        val cert = CertificateFactory.getInstance("X.509").generateCertificate(
            ByteArrayInputStream(Base64.getDecoder().decode(BuildConfig.LAB_CA))
        )
        val roots = KeyStore.getInstance(KeyStore.getDefaultType()).apply {
            load(null, null)
            setCertificateEntry("lab", cert)
        }
        val trust = TrustManagerFactory.getInstance(TrustManagerFactory.getDefaultAlgorithm()).apply { init(roots) }
        val factory = SSLContext.getInstance("TLS").apply { init(null, trust.trustManagers, null) }.socketFactory
        listOf(
            LabEndpoint("A", 18443, BuildConfig.LAB_A, factory),
            LabEndpoint("B", 18444, BuildConfig.LAB_B, factory),
        ).also { require(it[0].tenantId != it[1].tenantId) }
    }
}
