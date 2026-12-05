/**
 * The customer signs on the screen; the drawing is saved as a PNG document of
 * type "signature". Drawn in a small web canvas (react-native-webview is
 * already in the app), so no extra native drawing library is needed.
 */
import { useRef, useState, type ComponentRef } from "react";
import { Modal, View } from "react-native";
import { WebView } from "react-native-webview";
import { colors, radius, space } from "@/theme";
import { Button, Text } from "./ui";

const PAGE = `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1,user-scalable=no">
<style>html,body{margin:0;height:100%;background:#fff;touch-action:none}canvas{width:100%;height:100%;display:block}</style></head>
<body><canvas id="c"></canvas><script>
var c=document.getElementById('c'),x=c.getContext('2d'),r=window.devicePixelRatio||1,drawn=false,last=null;
function size(){c.width=c.clientWidth*r;c.height=c.clientHeight*r;x.scale(r,r);x.lineWidth=2.5;x.lineCap='round';x.lineJoin='round';x.strokeStyle='#141B2D';}
size();
function pt(e){var b=c.getBoundingClientRect(),t=e.touches?e.touches[0]:e;return{x:t.clientX-b.left,y:t.clientY-b.top};}
function start(e){e.preventDefault();last=pt(e);}
function move(e){if(!last)return;e.preventDefault();var p=pt(e);x.beginPath();x.moveTo(last.x,last.y);x.lineTo(p.x,p.y);x.stroke();last=p;drawn=true;}
function end(){last=null;}
c.addEventListener('touchstart',start);c.addEventListener('touchmove',move);c.addEventListener('touchend',end);
c.addEventListener('mousedown',start);c.addEventListener('mousemove',move);c.addEventListener('mouseup',end);
window.clearPad=function(){x.clearRect(0,0,c.width,c.height);drawn=false;};
window.savePad=function(){window.ReactNativeWebView.postMessage(drawn?c.toDataURL('image/png').split(',')[1]:'');};
</script></body></html>`;

export function SignaturePad({ visible, onSave, onCancel }: { visible: boolean; onSave: (base64Png: string) => void; onCancel: () => void }) {
  const web = useRef<ComponentRef<typeof WebView>>(null);
  const [empty, setEmpty] = useState(false);
  return (
    <Modal visible={visible} animationType="slide" onRequestClose={onCancel}>
      <View style={{ flex: 1, backgroundColor: colors.mist, padding: space.xl, gap: space.md }}>
        <Text variant="heading">Customer signature</Text>
        <Text color={colors.slate}>Ask the customer to sign inside the box with a finger.</Text>
        <View style={{ flex: 1, borderRadius: radius.md, borderWidth: 1.5, borderColor: colors.line, overflow: "hidden", backgroundColor: colors.paper }}>
          <WebView
            ref={web}
            source={{ html: PAGE }}
            originWhitelist={["about:blank"]}
            scrollEnabled={false}
            onMessage={(e: { nativeEvent: { data: string } }) => {
              if (!e.nativeEvent.data) return setEmpty(true);
              setEmpty(false);
              onSave(e.nativeEvent.data);
            }}
          />
        </View>
        {empty ? <Text color={colors.red}>Nothing is signed yet.</Text> : null}
        <View style={{ flexDirection: "row", gap: space.md }}>
          <Button label="Clear" tone="secondary" icon="eraser" onPress={() => web.current?.injectJavaScript("clearPad();true;")} style={{ flex: 1 }} />
          <Button label="Cancel" tone="quiet" onPress={onCancel} style={{ flex: 1 }} />
          <Button label="Save" icon="check" onPress={() => web.current?.injectJavaScript("savePad();true;")} style={{ flex: 1 }} />
        </View>
      </View>
    </Modal>
  );
}
