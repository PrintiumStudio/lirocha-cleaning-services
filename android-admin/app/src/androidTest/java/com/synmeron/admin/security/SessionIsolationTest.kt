package com.synmeron.admin.security
import androidx.test.ext.junit.runners.AndroidJUnit4
import androidx.test.platform.app.InstrumentationRegistry
import com.synmeron.admin.MainActivity
import androidx.test.core.app.ActivityScenario
import android.view.WindowManager
import org.junit.Assert.*
import org.junit.Test
import org.junit.Rule
import androidx.compose.ui.test.*
import androidx.compose.ui.test.junit4.createComposeRule
import androidx.compose.runtime.*
import androidx.compose.ui.platform.*
import androidx.compose.ui.unit.*
import androidx.compose.ui.semantics.SemanticsProperties
import android.content.res.Configuration
import java.util.Locale
import com.synmeron.admin.R
import com.synmeron.admin.data.*
import com.synmeron.admin.network.Overview
import com.synmeron.admin.ui.*
import org.junit.runner.RunWith
@RunWith(AndroidJUnit4::class)
class SessionIsolationTest {
    @Test fun keyAndBinding(){val k=LocalUnlock();try{k.create("scope-a".toByteArray());assertTrue(k.verify("scope-a".toByteArray()));assertFalse(k.verify("scope-b".toByteArray()))}finally{k.clear()}}
    @Test fun keyLoss(){val k=LocalUnlock();k.create("a".toByteArray());k.clear();assertFalse(k.verify("a".toByteArray()))}
    @Test fun secureWindow(){ActivityScenario.launch(MainActivity::class.java).use{it.onActivity{a->assertTrue(a.window.attributes.flags and WindowManager.LayoutParams.FLAG_SECURE!=0)}}}
    @Test fun noPersistentCredentials(){val c=InstrumentationRegistry.getInstrumentation().targetContext;assertEquals("",c.getString(com.synmeron.admin.R.string.core_origin));assertFalse(java.io.File(c.applicationInfo.dataDir,"shared_prefs").walkTopDown().any{it.isFile&&it.readText().contains("Bearer ")})}

    @Test fun ciphertextTamperRejected(){
        val key=LocalUnlock();val aad="scope-a".toByteArray()
        try{key.create(aad);assertTrue(key.verify(aad))
            // Instrumentation only: flip a byte of the private in-memory ciphertext, no runtime test hook.
            val f=LocalUnlock::class.java.getDeclaredField("ciphertext").apply{isAccessible=true}
            val bytes=f.get(key) as ByteArray;bytes[0]=(bytes[0].toInt() xor 1).toByte()
            assertFalse(key.verify(aad))
        }finally{key.clear()}
    }
}

@RunWith(AndroidJUnit4::class)
class RenderedAccessibilityTest {
    @get:Rule val rule=createComposeRule()
    @Test fun actualScreensAtTwoHundredPercentAndThreeLocales(){
        val base=InstrumentationRegistry.getInstrumentation().targetContext
        var language by mutableStateOf("en-US")
        var dashboard by mutableStateOf(false)
        rule.setContent {
            val config=remember(language){Configuration(base.resources.configuration).apply{setLocale(Locale.forLanguageTag(language));fontScale=2f}}
            val ctx=remember(config){base.createConfigurationContext(config)}
            val density=LocalDensity.current.density
            CompositionLocalProvider(LocalContext provides ctx,LocalConfiguration provides config,LocalDensity provides Density(density,2f)){
                SynmeronTheme(false){
                    key(language,dashboard){
                        if(dashboard) DashboardScreen(SessionView(Phase.AUTHENTICATED,TenantContext("aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa",true,setOf("crm"),"Synthetic","starter",5),Actor(1,Role.owner),Overview(1,2,3,4,5)),{}, {})
                        else LoginScreen(SessionView()){_,_->}
                    }
                }
            }
        }
        for(lang in listOf("en-US","pt-BR","es")){
            rule.runOnIdle{language=lang;dashboard=false}
            val ctx=base.createConfigurationContext(Configuration(base.resources.configuration).apply{setLocale(Locale.forLanguageTag(lang));fontScale=2f})
            rule.onAllNodesWithText(ctx.getString(R.string.sign_in)).onFirst().assertExists()
            rule.onNodeWithTag("login_email").performScrollTo().assertIsDisplayed().assertHeightIsAtLeast(48.dp).performTextInput("synthetic@example.invalid")
            val password=rule.onNodeWithTag("login_password")
            password.performScrollTo().assertIsDisplayed().assertHeightIsAtLeast(48.dp).assert(SemanticsMatcher.keyIsDefined(SemanticsProperties.Password))
            password.performTextInput("synthetic")
            rule.onNodeWithTag("password_toggle").performScrollTo().assertHasClickAction().assertHeightIsAtLeast(48.dp).performClick()
            rule.onNodeWithTag("password_toggle").performClick()
            rule.onNodeWithTag("login_submit").performScrollTo().assertIsDisplayed().assertIsEnabled().assertHasClickAction().assertHeightIsAtLeast(48.dp)
            rule.runOnIdle{dashboard=true}
            rule.onNodeWithTag("verified_dashboard").assertExists().assertTextEquals(ctx.getString(R.string.dashboard))
            rule.onNodeWithTag("dashboard_refresh").performScrollTo().assertHasClickAction().assertHeightIsAtLeast(48.dp)
            rule.onNodeWithTag("logout").performScrollTo().assertIsDisplayed().assertHasClickAction().assertHeightIsAtLeast(48.dp)
        }
    }
}
