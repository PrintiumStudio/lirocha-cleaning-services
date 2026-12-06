package com.synmeron.admin.ui
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.input.*
import androidx.compose.ui.unit.dp
import com.synmeron.admin.R
import com.synmeron.admin.data.*

@Composable fun LoginScreen(state: SessionView, submit:(String,String)->Unit) {
    var email by remember { mutableStateOf("") }
    var password by remember { mutableStateOf("") }
    var visible by remember { mutableStateOf(false) }
    val busy=state.phase==Phase.VERIFYING
    Column(Modifier.fillMaxSize().safeDrawingPadding().padding(24.dp).verticalScroll(rememberScrollState()),verticalArrangement=Arrangement.spacedBy(12.dp)) {
        Text(stringResource(R.string.app_name),style=MaterialTheme.typography.headlineMedium)
        Text(stringResource(R.string.sign_in),style=MaterialTheme.typography.headlineSmall,modifier=Modifier.semantics{heading()})
        Text(stringResource(when(state.phase){Phase.DENIED->R.string.auth_denied;Phase.UNAVAILABLE->R.string.auth_unavailable;Phase.EXPIRED->R.string.auth_expired;Phase.LOCKED->R.string.auth_locked;else->if(state.logoutUncertain) R.string.logout_uncertain else R.string.auth_help}))
        OutlinedTextField(email,{email=it.take(254)},label={Text(stringResource(R.string.email))},singleLine=true,enabled=!busy,keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Email),modifier=Modifier.fillMaxWidth().heightIn(min=48.dp).testTag("login_email"))
        OutlinedTextField(password,{password=it.take(72)},label={Text(stringResource(R.string.password))},singleLine=true,enabled=!busy,
            visualTransformation=if(visible) VisualTransformation.None else PasswordVisualTransformation(),keyboardOptions=KeyboardOptions(keyboardType=KeyboardType.Password),
            trailingIcon={TextButton(onClick={visible=!visible},modifier=Modifier.heightIn(min=48.dp).testTag("password_toggle")){Text(stringResource(if(visible) R.string.hide_password else R.string.show_password))}},modifier=Modifier.fillMaxWidth().heightIn(min=48.dp).testTag("login_password"))
        Button(onClick={val e=email;val p=password;password="";visible=false;submit(e,p)},enabled=!busy&&email.isNotBlank()&&password.isNotEmpty(),modifier=Modifier.fillMaxWidth().heightIn(min=48.dp).testTag("login_submit")){Text(stringResource(R.string.sign_in))}
        if(busy) CircularProgressIndicator()
    }
}
