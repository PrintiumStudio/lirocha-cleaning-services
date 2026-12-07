buildscript {
    configurations.configureEach {
        // Apply security constraints only to modules already requested; no runtime libraries added.
        resolutionStrategy.eachDependency {
            val group = requested.group
            val name = requested.name
            val version = requested.version.orEmpty()
            val patched = when {
                group == "io.netty" && name.startsWith("netty-") && version.startsWith("4.1.") -> "4.1.137.Final"
                group == "org.bouncycastle" && name.endsWith("-jdk18on") -> "1.85"
                group == "com.google.guava" && name == "guava" && version.endsWith("-jre") -> "33.7.2-jre"
                group == "com.google.guava" && name == "guava" && version.endsWith("-android") -> "33.7.2-android"
                group == "com.google.protobuf" && name in setOf("protobuf-java", "protobuf-kotlin", "protobuf-javalite", "protobuf-kotlin-lite") && version.startsWith("3.") -> "3.25.5"
                group == "org.apache.commons" && name == "commons-compress" -> "1.26.0"
                group == "org.apache.commons" && name == "commons-lang3" -> "3.18.0"
                group == "org.apache.httpcomponents" && name == "httpclient" && version.startsWith("4.") -> "4.5.14"
                group == "org.bitbucket.b_c" && name == "jose4j" -> "0.9.6"
                group == "org.jdom" && name == "jdom2" -> "2.0.6.1"
                group == "io.opentelemetry" && name in setOf("opentelemetry-api", "opentelemetry-context") -> "1.67.0"
                else -> null
            }
            if (patched != null) {
                // Never downgrade a requested release. Version comparison is numeric for these
                // explicitly selected stable Maven families; qualifier variants are preserved.
                fun parts(v: String) = v.substringBefore('-').removeSuffix(".Final").split('.').map { it.toIntOrNull() ?: 0 }
                val old = parts(version)
                val next = parts(patched)
                val cmp = (0 until maxOf(old.size, next.size)).map { (next.getOrElse(it){0}).compareTo(old.getOrElse(it){0}) }.firstOrNull { it != 0 } ?: 0
                if (cmp > 0) {
                    useVersion(patched)
                    because("Reviewed foundation security constraint; exact resolved version locked and scanned")
                }
            }
        }
    }
}

plugins {
    alias(libs.plugins.android.application) apply false
    alias(libs.plugins.kotlin.android) apply false
    alias(libs.plugins.kotlin.compose) apply false
    alias(libs.plugins.ksp) apply false

}
