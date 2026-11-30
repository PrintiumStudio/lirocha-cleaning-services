package com.lirocha.cleaningservices
import org.junit.Test
import org.junit.Assert.*
import com.lirocha.cleaningservices.data.Draft
class ContractTest{
 @Test fun draftIsLocalSingleton(){assertEquals(1,Draft(city="Manchester",service="Deep Cleaning").id)}
}
