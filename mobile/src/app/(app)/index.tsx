import { View } from "react-native";
import { Card, Page, ScreenHeader } from "@/components/Screen";
import { Text } from "@/components/ui";
import { colors, space } from "@/theme";

/** Home. Task 9 replaces this with the officer's dashboard and lead lists. */
export default function Home() {
  return (
    <View style={{ flex: 1 }}>
      <ScreenHeader title="Fundit Field" subtitle="Loan applications in the field" back={null} />
      <Page>
        <Card>
          <View style={{ gap: space.sm }}>
            <Text variant="title">Welcome</Text>
            <Text color={colors.slate}>Your leads and applications will appear here.</Text>
          </View>
        </Card>
      </Page>
    </View>
  );
}
