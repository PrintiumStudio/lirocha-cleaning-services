package com.synmeron.admin.security

import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import java.security.KeyStore
import java.security.SecureRandom
import java.util.UUID
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

interface SessionMarker {
    fun create(aad: ByteArray)
    fun verify(aad: ByteArray): Boolean
    fun clear()
}
class LocalUnlock : SessionMarker {
    private val store = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
    private var alias: String? = null
    private var iv: ByteArray? = null
    private var ciphertext: ByteArray? = null
    private var marker: ByteArray? = null
    @Synchronized fun removeStale() {
        check(alias == null)
        store.aliases().toList().filter { it.startsWith("synmeron.13b.session.") }.forEach { store.deleteEntry(it) }
    }
    @Synchronized override fun create(aad: ByteArray) {
        clear()
        val name = "synmeron.13b.session." + UUID.randomUUID()
        alias = name
        try {
            val generator = KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore")
            generator.init(KeyGenParameterSpec.Builder(name, KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT)
                .setKeySize(256).setBlockModes(KeyProperties.BLOCK_MODE_GCM)
                .setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).setRandomizedEncryptionRequired(true).build())
            val key = generator.generateKey()
            check(key.encoded == null)
            val value = ByteArray(32).also { SecureRandom().nextBytes(it) }
            marker = value
            val cipher = Cipher.getInstance("AES/GCM/NoPadding")
            cipher.init(Cipher.ENCRYPT_MODE, key)
            cipher.updateAAD(aad)
            iv = cipher.iv
            ciphertext = cipher.doFinal(value)
        } catch (e: Exception) { clear(); throw e }
    }
    @Synchronized override fun verify(aad: ByteArray): Boolean = try {
        val key = store.getKey(alias ?: error("No marker"), null) as SecretKey
        val cipher = Cipher.getInstance("AES/GCM/NoPadding")
        cipher.init(Cipher.DECRYPT_MODE, key, GCMParameterSpec(128, iv ?: error("No IV")))
        cipher.updateAAD(aad)
        val result = cipher.doFinal(ciphertext ?: error("No ciphertext"))
        try { java.security.MessageDigest.isEqual(result, marker) } finally { result.fill(0) }
    } catch (_: Exception) { false }
    @Synchronized override fun clear() {
        marker?.fill(0); ciphertext?.fill(0); iv?.fill(0)
        marker = null; ciphertext = null; iv = null
        val old = alias; alias = null
        if (old != null) store.deleteEntry(old)
    }
}
