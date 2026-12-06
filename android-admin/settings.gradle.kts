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
            "org.bouncycastle:bcutil-jdk18on:1.79" to "1.85"
        )
        context.details.allVariants {
            withDependencies {
                forEach { dependency ->
                    val key = dependency.group + ":" + dependency.name + ":" + dependency.versionConstraint.requiredVersion
                    val patched = patchedVersions[key]
                    if (patched != null) {
                        dependency.version { require(patched) }
                        dependency.because("13A: replace exact vulnerable dependency edge, including detached lint graph")
                    }
                }
            }
            withDependencyConstraints {
                forEach { constraint ->
                    val key = constraint.group + ":" + constraint.name + ":" + constraint.versionConstraint.requiredVersion
                    val patched = patchedVersions[key]
                    if (patched != null) {
                        constraint.version { require(patched) }
                        constraint.because("13A: replace exact vulnerable constraint")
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
