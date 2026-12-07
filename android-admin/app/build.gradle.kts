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
                    because("Reviewed foundation transitive alignment; strict checksum and lock evidence required")
                }
            }
        }
    }
}

plugins {
    alias(libs.plugins.android.application)
    alias(libs.plugins.kotlin.android)
    alias(libs.plugins.kotlin.compose)
    alias(libs.plugins.ksp)
}
android {
    namespace = "com.synmeron.admin"
    compileSdk = 36
    buildToolsVersion = "36.0.0"
    defaultConfig {
        applicationId = "com.synmeron.admin"
        minSdk = 26
        targetSdk = 36
        versionCode = 2
        versionName = "0.2.0-session-core"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }
    buildFeatures { compose = true }
    // Optional isolated debug-only generated lab resource overlay, never in normal build.
    val labResources = providers.gradleProperty("synmeronLabResources").orNull
    if (labResources != null) {
        val directory = file(labResources).canonicalFile
        require(directory.isDirectory && directory.name == "13b-lab-res")
        sourceSets.getByName("debug").res.srcDir(directory)
    }
    compileOptions {
        sourceCompatibility = JavaVersion.VERSION_17
        targetCompatibility = JavaVersion.VERSION_17
    }
    buildTypes {
        release {
            isMinifyEnabled = false
            proguardFiles(getDefaultProguardFile("proguard-android-optimize.txt"), "proguard-rules.pro")
        }
    }
}
kotlin { jvmToolchain(17) }
dependencyLocking {
    lockAllConfigurations()
    lockMode.set(org.gradle.api.artifacts.dsl.LockMode.STRICT)
}
dependencies {
    // P0 only: candidate dependency declarations, no offline source or worker.
    implementation(libs.room.runtime)
    ksp(libs.room.compiler)
    androidTestImplementation(libs.room.testing)
    implementation(libs.work.runtime)
    androidTestImplementation(libs.work.testing)
    implementation(libs.core.ktx)
    implementation(libs.activity.compose)
    implementation(platform(libs.compose.bom))
    implementation(libs.compose.ui)
    implementation(libs.compose.foundation)
    implementation(libs.compose.material3)
    testImplementation(libs.junit)
    androidTestImplementation(platform(libs.compose.bom))
    androidTestImplementation(libs.test.core)
    androidTestImplementation(libs.test.runner)
    androidTestImplementation(libs.test.junit)
    androidTestImplementation(libs.compose.ui.test)
    debugImplementation(libs.compose.ui.test.manifest)
}

configurations.configureEach {
    // Apply security constraints only to modules already requested; no runtime libraries added.
    resolutionStrategy.eachDependency {
        val group = requested.group
        val name = requested.name
        val version = requested.version.orEmpty()
        val patched = when {
            group == "org.jetbrains.kotlin" && name in setOf("kotlin-stdlib", "kotlin-stdlib-common") && version == "2.1.0" -> "2.2.0"
            group == "androidx.annotation" && name == "annotation-experimental" && version in setOf("1.4.1") -> "1.5.0"
            group == "androidx.collection" && name == "collection" && version in setOf("1.4.2") -> "1.5.0"
            group == "androidx.collection" && name == "collection-jvm" && version in setOf("1.4.2") -> "1.5.0"
            group == "androidx.collection" && name == "collection-ktx" && version in setOf("1.4.2") -> "1.5.0"
            group == "androidx.lifecycle" && name == "lifecycle-common" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-common-java8" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-common-jvm" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-livedata-core" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-process" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-runtime" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-runtime-android" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-runtime-compose" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-runtime-compose-android" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-runtime-ktx" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-runtime-ktx-android" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-viewmodel" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-viewmodel-android" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-viewmodel-compose" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-viewmodel-compose-android" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-viewmodel-ktx" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-viewmodel-savedstate" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "androidx.lifecycle" && name == "lifecycle-viewmodel-savedstate-android" && version in setOf("2.6.1", "2.6.2", "2.8.7") -> "2.9.4"
            group == "org.jetbrains.kotlinx" && name == "kotlinx-coroutines-android" && version in setOf("1.6.4", "1.7.3", "1.8.0", "1.8.1", "1.9.0") -> "1.10.2"
            group == "org.jetbrains.kotlinx" && name == "kotlinx-coroutines-core" && version in setOf("1.6.4", "1.7.3", "1.8.0", "1.8.1", "1.9.0") -> "1.10.2"
            group == "org.jetbrains.kotlinx" && name == "kotlinx-coroutines-core-jvm" && version in setOf("1.6.4", "1.7.3", "1.8.0", "1.8.1", "1.9.0") -> "1.10.2"
            group == "org.jetbrains.kotlinx" && name == "kotlinx-coroutines-test" && version in setOf("1.6.4", "1.7.3", "1.8.0", "1.8.1", "1.9.0") -> "1.10.2"
            group == "org.jetbrains.kotlinx" && name == "kotlinx-coroutines-test-jvm" && version in setOf("1.6.4", "1.7.3", "1.8.0", "1.8.1", "1.9.0") -> "1.10.2"
            group == "org.jetbrains.kotlinx" && name == "kotlinx-coroutines-bom" && version in setOf("1.6.4", "1.7.3", "1.8.0", "1.8.1", "1.9.0") -> "1.10.2"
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

tasks.register("resolveFoundationGraph") {
    doLast {
        // UTP host tools have a standalone artifact graph. Resolve it explicitly
        // because instrumentation consumes the prebuilt APKs on another runner.
        // AGP app/test classpaths contain project variants, whose artifact type
        // must be selected by the actual AGP tasks, not Configuration.resolve().
        // The mandatory assembleDebug, assembleDebugAndroidTest, lintDebug and
        // testDebugUnitTest tasks resolve those classpaths with strict verification
        // and record their dependency locks in the same Gradle invocation.
        val targets = configurations.filter {
            it.isCanBeResolved && it.name.startsWith("_internal-unified-test-platform")
        }
        check(targets.isNotEmpty()) { "Missing UTP host configurations" }
        targets.sortedBy { it.name }.forEach { config ->
            val artifacts = config.resolve()
            check(artifacts.isNotEmpty()) { "Empty UTP graph: " + config.name }
            logger.lifecycle("13A_RESOLVED " + config.name + " artifacts=" + artifacts.size)
        }
    }
}
