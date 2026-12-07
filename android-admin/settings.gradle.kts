pluginManagement {
    repositories {
        // Only this marker is restricted: Maven Central bytes match the reviewed checksum.
        exclusiveContent {
            forRepository { mavenCentral() }
            filter { includeModule("org.jetbrains.kotlin.android", "org.jetbrains.kotlin.android.gradle.plugin") }
        }
        google()
        mavenCentral()
        gradlePluginPortal()
    }
}
// AGP lint uses detached configurations, which do not inherit configureEach rules.
// Rewrite only the known vulnerable dependency edges in repository metadata.
// The artifact verification gate continues to reject the superseded coordinates.
abstract class FoundationSecurityMetadataRule : org.gradle.api.artifacts.ComponentMetadataRule {
    override fun execute(context: org.gradle.api.artifacts.ComponentMetadataContext) {
        val patchedVersions = mapOf(
            "com.google.guava:guava:33.3.1-jre" to "33.7.2-jre",
            "com.google.guava:guava:33.3.1-android" to "33.7.2-android",
            "org.apache.commons:commons-compress:1.21" to "1.26.0",
            "org.apache.commons:commons-lang3:3.14.0" to "3.18.0",
            "org.apache.httpcomponents:httpclient:4.5.6" to "4.5.14",
            "org.bouncycastle:bcpkix-jdk18on:1.79" to "1.85",
            "org.bouncycastle:bcprov-jdk18on:1.79" to "1.85",
            "org.bouncycastle:bcutil-jdk18on:1.79" to "1.85",
            // UTP requested 2.1.0, which is absent from the reviewed verification seed.
            // Upgrade these exact transitive edges only; preserve all newer requests.
            "org.jetbrains.kotlin:kotlin-stdlib:2.1.0" to "2.2.0",
            "org.jetbrains.kotlin:kotlin-stdlib-common:2.1.0" to "2.2.0",
            // 13A: align existing transitive edges to the previously verified Android graph.
            // 13C-P0 owner-authorized exact edge: retain the certified KTX release.
            "androidx.concurrent:concurrent-futures-ktx:1.1.0" to "1.2.0",
            "androidx.annotation:annotation-experimental:1.4.1" to "1.5.0",
            "androidx.collection:collection:1.4.2" to "1.5.0",
            "androidx.collection:collection-jvm:1.4.2" to "1.5.0",
            "androidx.collection:collection-ktx:1.4.2" to "1.5.0",
            "androidx.lifecycle:lifecycle-common:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-common:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-common:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-common-java8:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-common-java8:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-common-java8:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-common-jvm:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-common-jvm:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-common-jvm:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-livedata-core:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-livedata-core:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-livedata-core:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-process:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-process:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-process:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-android:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-android:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-android:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-compose:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-compose:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-compose:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-compose-android:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-compose-android:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-compose-android:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-ktx:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-ktx:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-ktx:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-ktx-android:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-ktx-android:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-runtime-ktx-android:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-android:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-android:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-android:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-compose:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-compose:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-compose:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-compose-android:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-compose-android:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-compose-android:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-ktx:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-ktx:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-ktx:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-savedstate:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-savedstate:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-savedstate:2.8.7" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-savedstate-android:2.6.1" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-savedstate-android:2.6.2" to "2.9.4",
            "androidx.lifecycle:lifecycle-viewmodel-savedstate-android:2.8.7" to "2.9.4",
            "org.jetbrains.kotlinx:kotlinx-coroutines-android:1.6.4" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-android:1.7.3" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-android:1.8.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-android:1.8.1" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-android:1.9.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core:1.6.4" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core:1.7.3" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core:1.8.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core:1.8.1" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core:1.9.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core-jvm:1.6.4" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core-jvm:1.7.3" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core-jvm:1.8.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core-jvm:1.8.1" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-core-jvm:1.9.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test:1.6.4" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test:1.7.3" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test:1.8.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test:1.8.1" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test:1.9.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test-jvm:1.6.4" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test-jvm:1.7.3" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test-jvm:1.8.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test-jvm:1.8.1" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-test-jvm:1.9.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-bom:1.6.4" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-bom:1.7.3" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-bom:1.8.0" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-bom:1.8.1" to "1.10.2",
            "org.jetbrains.kotlinx:kotlinx-coroutines-bom:1.9.0" to "1.10.2"
        )
        // 13C-P0: normalize only the existing Compose runtime-android 1.9.4
        // request for kotlin-stdlib-common 2.0.21 to the version already
        // selected in the candidate graph. This does not add a dependency,
        // change the compiler, or affect the UTP host's Kotlin 2.2.0.
        val composeRuntime = context.details.id.group == "androidx.compose.runtime" &&
            context.details.id.name == "runtime-android" && context.details.id.version == "1.9.4"
        fun reviewedVersion(key: String): String? =
            if (composeRuntime && key == "org.jetbrains.kotlin:kotlin-stdlib-common:2.0.21") "2.4.21"
            else patchedVersions[key]
        context.details.allVariants {
            withDependencies {
                forEach { dependency ->
                    val key = dependency.group + ":" + dependency.name + ":" + dependency.versionConstraint.requiredVersion
                    val patched = reviewedVersion(key)
                    if (patched != null) {
                        dependency.version { require(patched) }
                        dependency.because("13A: replace reviewed dependency edge; strict verification remains required")
                    }
                }
            }
            withDependencyConstraints {
                forEach { constraint ->
                    val key = constraint.group + ":" + constraint.name + ":" + constraint.versionConstraint.requiredVersion
                    val patched = reviewedVersion(key)
                    if (patched != null) {
                        constraint.version { require(patched) }
                        constraint.because("13A: replace reviewed dependency constraint")
                    }
                }
            }
        }
    }
}

dependencyResolutionManagement {
    components {
        all(FoundationSecurityMetadataRule::class.java)
    }
    repositoriesMode.set(RepositoriesMode.FAIL_ON_PROJECT_REPOS)
    repositories { google(); mavenCentral() }
}
rootProject.name = "SynmeronAdmin"
include(":app")
