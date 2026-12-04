plugins {
    id("com.android.application")
    id("org.jetbrains.kotlin.android")
    id("org.jetbrains.kotlin.plugin.compose")
}
android {
    namespace = "com.synmeron.admin"
    compileSdk = 35
    defaultConfig {
        applicationId = "com.synmeron.admin"
        minSdk = 26
        targetSdk = 35
        versionCode = 1
        versionName = "0.1.0-lab"
        testInstrumentationRunner = "androidx.test.runner.AndroidJUnitRunner"
    }
    buildTypes {
        debug {
            applicationIdSuffix = ".lab"
            val ca = providers.gradleProperty("labCertificate").orElse("").get()
            val tenantA = providers.gradleProperty("labTenantA").orElse("").get()
            val tenantB = providers.gradleProperty("labTenantB").orElse("").get()
            require(ca.length <= 4096 && ca.matches(Regex("[A-Za-z0-9+/=]*")))
            require(listOf(tenantA, tenantB).all { it.matches(Regex("[a-f0-9-]{0,36}")) })
            buildConfigField("String", "LAB_CA", "\"$ca\"")
            buildConfigField("String", "LAB_A", "\"$tenantA\"")
            buildConfigField("String", "LAB_B", "\"$tenantB\"")
        }
    }
    buildFeatures { compose = true; buildConfig = true }
    compileOptions { sourceCompatibility = JavaVersion.VERSION_17; targetCompatibility = JavaVersion.VERSION_17 }
    kotlinOptions { jvmTarget = "17" }
}
dependencies {
    implementation(platform("androidx.compose:compose-bom:2024.12.01"))
    implementation("androidx.activity:activity-compose:1.10.0")
    implementation("androidx.compose.material3:material3")
    implementation("androidx.compose.foundation:foundation")
    testImplementation("junit:junit:4.13.2")
    androidTestImplementation("androidx.test.ext:junit:1.2.1")
    androidTestImplementation("androidx.test:runner:1.6.2")
    androidTestImplementation("androidx.test:core:1.6.1")
    androidTestImplementation(platform("androidx.compose:compose-bom:2024.12.01"))
    androidTestImplementation("androidx.compose.ui:ui-test-junit4")
    debugImplementation("androidx.compose.ui:ui-test-manifest")
}
