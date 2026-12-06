package com.synmeron.admin.network
enum class Endpoint(val method: String, val path: String, val authenticated: Boolean) {
    CONTEXT("GET","/api/v1/tenant/context",false),
    LOGIN("POST","/api/v1/auth/login",false),
    ME("GET","/api/v1/me",true),
    OVERVIEW("GET","/api/v1/admin/overview",true),
    LOGOUT("POST","/api/v1/auth/logout",true);
    companion object {
        fun find(method: String, path: String) = entries.firstOrNull { it.method == method && it.path == path }
    }
}
