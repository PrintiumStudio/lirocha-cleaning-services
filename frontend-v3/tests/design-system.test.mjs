import test from 'node:test';
import assert from 'node:assert/strict';
import {tokens,contrast} from '../src/design-system/tokens.ts';
test('official palette and immutable tokens',()=>{assert.deepEqual([tokens.color.navy,tokens.color.green,tokens.color.white,tokens.color.ink,tokens.color.border],['#081D70','#087C13','#FFFFFF','#24324B','#CDD5E5']);assert.ok(Object.isFrozen(tokens)&&Object.isFrozen(tokens.color)&&Object.isFrozen(tokens.space));assert.equal(tokens.target,44);});
test('text and control contrast',()=>{const c=tokens.color;for(const [a,b] of [[c.white,c.navy],[c.white,c.navyLight],[c.white,c.green],[c.ink,c.white],[c.ink,c.surface],[c.danger,c.white],[c.danger,c.surface]])assert.ok(contrast(a,b)>=4.5,a+' '+b);for(const [a,b] of [[c.controlBorder,c.white],[c.controlBorder,c.surface],[c.focus,c.white],[c.focus,c.surface]])assert.ok(contrast(a,b)>=3,a+' '+b);});
test('contrast validation',()=>{assert.equal(contrast('#FFFFFF','#FFFFFF'),1);assert.equal(contrast('#000000','#FFFFFF'),21);assert.throws(()=>contrast('bad','#FFFFFF'));});
